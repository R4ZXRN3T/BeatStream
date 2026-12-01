<?php

require_once dirname(__DIR__) . "/dbConnection.php";

/**
 * Versioned PostgreSQL migrations, run by database/migrate.php (automatically when the Docker image starts).
 * See database/migrations/README.md for how to write one.
 *
 * Migrations are files in database/migrations named <version>_<name>.sql or <version>_<name>.php, e.g.
 * 0002_add_genres.sql. Applied versions are recorded in the schema_migrations table, each one is applied exactly
 * once, in ascending order. Every migration runs in a transaction together with its schema_migrations row, so a
 * failing migration leaves nothing behind.
 */
final class Migrator
{
	public const string TABLE = 'schema_migrations';
	public const string DIRECTORY = __DIR__ . '/migrations';

	private const string FILE_PATTERN = '/^(\d+)_([A-Za-z0-9_\-]+)\.(sql|php)$/';
	/** Arbitrary key for pg_advisory_lock(), the same for every BeatStream instance */
	private const int LOCK_KEY = 4_242_017_031;

	/** @var callable(string): void */
	private $log;

	/**
	 * @param callable(string): void|null $log receives progress messages (default: stdout)
	 */
	public function __construct(
		private readonly PDO    $pdo,
		private readonly string $directory = self::DIRECTORY,
		?callable               $log = null,
	)
	{
		$this->log = $log ?? static function (string $message): void {
			echo $message, "\n";
		};
	}

	// ---------------------------------------------------------------------------------------------------------- connection

	/**
	 * Connects to the database from $config (DBConn::config()). Retries for up to $waitSeconds while the server is
	 * not reachable yet (e.g. the database container is still starting) and creates the database if it does not exist.
	 *
	 * @param array{host: string, port: int, name: string, user: string, password: string} $config
	 * @param callable(string): void $log
	 * @throws PDOException|RuntimeException
	 */
	public static function connect(array $config, int $waitSeconds, bool $createDatabase, callable $log): PDO
	{
		$deadline = time() + $waitSeconds;
		$waiting = false;
		while (true) {
			try {
				return DBConn::connect($config['host'], $config['port'], $config['name'], $config['user'], $config['password']);
			} catch (PDOException $e) {
				if (preg_match('/database "[^"]*" does not exist/', $e->getMessage())) {
					if (!$createDatabase) throw $e;
					self::createDatabase($config, $log);
					continue;
				}
				// Wrong credentials do not fix themselves
				if (preg_match('/authentication failed|no pg_hba\.conf entry/', $e->getMessage()) || time() >= $deadline) throw $e;
				if (!$waiting) {
					$log("Waiting up to {$waitSeconds}s for the database server at {$config['host']}:{$config['port']} (" . self::shortMessage($e) . ")");
					$waiting = true;
				}
				sleep(2);
			}
		}
	}

	/**
	 * Creates the database $config['name'] with the encoding/collation the schema expects. Needs the CREATEDB
	 * privilege, otherwise create the database by hand.
	 */
	private static function createDatabase(array $config, callable $log): void
	{
		$name = $config['name'];
		$log("Database '$name' does not exist, creating it");

		try {
			// Any existing database works for CREATE DATABASE, "postgres" exists on every server
			$server = new PDO("pgsql:host={$config['host']};port={$config['port']};dbname=postgres", $config['user'], $config['password'],
				[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
			$quoted = '"' . str_replace('"', '""', $name) . '"';
			// Same as POSTGRES_INITDB_ARGS in compose.yaml: PostgreSQL's own collation (17+), independent of the C library
			$attempts = [];
			if ((int)$server->query("SHOW server_version_num")->fetchColumn() >= 170000) {
				$attempts[] = "CREATE DATABASE $quoted TEMPLATE template0 ENCODING 'UTF8' LOCALE_PROVIDER builtin BUILTIN_LOCALE 'C.UTF-8'";
			}
			$attempts[] = "CREATE DATABASE $quoted TEMPLATE template0 ENCODING 'UTF8'";
			foreach ($attempts as $i => $sql) {
				try {
					$server->exec($sql);
					return;
				} catch (PDOException $e) {
					// 42P04: created by another instance in the meantime
					if (($e->errorInfo[0] ?? '') === '42P04') return;
					if ($i === count($attempts) - 1) throw $e;
					$log("  " . self::shortMessage($e) . ", retrying without the builtin locale provider");
				}
			}
		} catch (PDOException $e) {
			throw new RuntimeException("Could not create the database '$name' (" . self::shortMessage($e) . "). "
				. "Create it by hand or give DB_USER the CREATEDB privilege.", 0, $e);
		}
	}

	private static function shortMessage(Throwable $e): string
	{
		return trim(preg_replace('/\s+/', ' ', $e->getMessage()));
	}

	// ---------------------------------------------------------------------------------------------------------- migrations

	/**
	 * Applies every pending migration. Returns the number of applied migrations.
	 * @throws RuntimeException when a migration fails (the remaining ones are not applied)
	 */
	public function migrate(): int
	{
		$available = $this->available();
		// Only one instance migrates at a time, the others wait (e.g. several containers starting at once)
		$this->pdo->query("SELECT pg_advisory_lock(" . self::LOCK_KEY . ")");
		try {
			$this->createTable();
			$applied = $this->applied();
			$this->checkApplied($available, $applied);

			$pending = array_diff_key($available, $applied);
			$latest = $applied === [] ? 0 : max(array_keys($applied));
			foreach ($pending as $migration) {
				if ($migration['version'] < $latest) {
					($this->log)("Note: {$migration['name']} is older than the newest applied migration ($latest), applying it anyway");
				}
				$this->apply($migration);
			}

			$version = max(array_keys($available + $applied) ?: [0]);
			($this->log)($pending === []
				? "Database schema is up to date (version $version)."
				: "Applied " . count($pending) . " migration(s), database schema is at version $version.");
			return count($pending);
		} finally {
			try {
				$this->pdo->query("SELECT pg_advisory_unlock(" . self::LOCK_KEY . ")");
			} catch (PDOException) {
				// The lock ends with the connection anyway
			}
		}
	}

	/**
	 * The migration files, sorted by version.
	 * @return array<int, array{version: int, name: string, file: string, checksum: string}>
	 */
	public function available(): array
	{
		$files = scandir($this->directory);
		if ($files === false) throw new RuntimeException("Migration directory $this->directory is not readable");

		$migrations = [];
		foreach ($files as $file) {
			if (!preg_match('/\.(sql|php)$/', $file)) continue; // README.md etc.
			if (!preg_match(self::FILE_PATTERN, $file, $m)) {
				throw new RuntimeException("Invalid migration file name '$file', expected <version>_<name>.sql or <version>_<name>.php");
			}
			$version = (int)$m[1];
			if (isset($migrations[$version])) {
				throw new RuntimeException("Migration $version exists twice: {$migrations[$version]['name']} and $file");
			}
			$path = $this->directory . '/' . $file;
			$migrations[$version] = [
				'version' => $version,
				'name' => $file,
				'file' => $path,
				'checksum' => self::checksum($path),
			];
		}
		ksort($migrations);
		return $migrations;
	}

	/** Line endings don't count, so a Windows checkout has the same checksums as the image. */
	private static function checksum(string $path): string
	{
		return $path
				|> file_get_contents(...)
				|> (fn($x) => str_replace("\r\n", "\n", $x))
				|> (fn($x) => hash('sha256', $x));
	}

	private function createTable(): void
	{
		if ($this->tableExists(self::TABLE)) return;

		// A database created before the migrations existed (from database/schema.pgsql.sql): it already has the schema
		// of migration 1, so only record that. Older schemas (before November 2026, without plays) can't be upgraded.
		$existing = $this->tableExists('users');
		if ($existing && !$this->tableExists('plays')) {
			throw new RuntimeException("The database has a BeatStream schema from before November 2026, which can't be upgraded automatically. "
				. "Use an empty database or restore a backup of a newer one.");
		}

		$this->pdo->exec("CREATE TABLE " . self::TABLE . " (
			version   INT PRIMARY KEY,
			name      VARCHAR(255) NOT NULL,
			checksum  CHAR(64)     NOT NULL,
			appliedAt TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0)
		)");

		if ($existing) {
			$first = $this->available()[1] ?? throw new RuntimeException("Migration 1 (initial schema) is missing");
			$this->record($first);
			($this->log)("Existing database without migration history: recorded {$first['name']} as applied");
		}
	}

	private function tableExists(string $table): bool
	{
		$stmt = $this->pdo->prepare("SELECT to_regclass(?) IS NOT NULL");
		$stmt->execute([$table]);
		return (bool)$stmt->fetchColumn();
	}

	private function record(array $migration): void
	{
		$this->pdo->prepare("INSERT INTO " . self::TABLE . " (version, name, checksum) VALUES (?, ?, ?)")
			->execute([$migration['version'], $migration['name'], $migration['checksum']]);
	}

	/**
	 * @return array<int, array{version: int, name: string, checksum: string, appliedAt: string}>
	 */
	public function applied(): array
	{
		if (!$this->tableExists(self::TABLE)) return [];
		$applied = [];
		foreach ($this->pdo->query("SELECT version, name, checksum, appliedAt FROM " . self::TABLE . " ORDER BY version")->fetchAll(PDO::FETCH_NUM) as [$version, $name, $checksum, $appliedAt]) {
			$applied[(int)$version] = ['version' => (int)$version, 'name' => $name, 'checksum' => trim($checksum), 'appliedAt' => (string)$appliedAt];
		}
		return $applied;
	}

	/** Warns about applied migrations that were changed or are unknown to this version of BeatStream. */
	private function checkApplied(array $available, array $applied): void
	{
		foreach ($applied as $version => $row) {
			if (!isset($available[$version])) {
				($this->log)("Warning: migration $version ({$row['name']}) is applied, but this version of BeatStream doesn't have it. Is the image older than the database?");
			} elseif ($available[$version]['checksum'] !== $row['checksum']) {
				($this->log)("Warning: {$available[$version]['name']} was changed after it was applied. Changes to applied migrations are not applied, add a new migration instead.");
			}
		}
	}

	private function apply(array $migration): void
	{
		$log = $this->log;
		$log("Applying {$migration['name']}");
		$start = microtime(true);

		$this->pdo->beginTransaction();
		try {
			if (str_ends_with($migration['file'], '.php')) {
				$this->runPhp($migration['file']);
			} else {
				$this->runSql($migration['file']);
			}
			$this->record($migration);
			$this->pdo->commit();
		} catch (Throwable $e) {
			if ($this->pdo->inTransaction()) $this->pdo->rollBack();
			throw new RuntimeException("Migration {$migration['name']} failed: " . self::shortMessage($e) . "\nNothing of it was applied (rolled back).", 0, $e);
		}
		$log(sprintf("  done (%.2f s)", microtime(true) - $start));
	}

	/**
	 * A PHP migration returns a function that gets the connection:
	 *   return function (PDO $db): void { ... };
	 * DBConn uses the same connection meanwhile, so the Database helpers work too (but not Database::transaction(),
	 * the migration already runs in a transaction).
	 */
	private function runPhp(string $file): void
	{
		$migration = (static fn(string $file) => require $file)($file);
		if (!is_callable($migration)) throw new RuntimeException("$file must return a function (PDO \$db): void");
		DBConn::useConnection($this->pdo);
		$migration($this->pdo);
	}

	private function runSql(string $file): void
	{
		$statements = self::splitStatements(file_get_contents($file));
		foreach ($statements as $i => $statement) {
			try {
				$this->pdo->exec($statement);
			} catch (PDOException $e) {
				$preview = preg_replace('/\s+/', ' ', $statement);
				if (strlen($preview) > 120) $preview = substr($preview, 0, 117) . '...'; // no mbstring in the image
				throw new RuntimeException("statement " . ($i + 1) . " of " . count($statements) . " ($preview): " . $e->getMessage(), 0, $e);
			}
		}
	}

	// ---------------------------------------------------------------------------------------------------------- SQL files

	/**
	 * Splits an SQL file into single statements at semicolons outside of strings, quoted identifiers, comments and
	 * dollar quotes ($$ ... $$, e.g. function bodies). Line comments are removed.
	 * @return string[]
	 */
	public static function splitStatements(string $sql): array
	{
		$statements = [];
		$current = '';
		$hasCode = false; // the current statement contains more than whitespace and comments
		$length = strlen($sql);

		for ($i = 0; $i < $length;) {
			$char = $sql[$i];
			$next = $sql[$i + 1] ?? '';

			// -- line comment
			if ($char === '-' && $next === '-') {
				$end = strpos($sql, "\n", $i);
				$i = $end === false ? $length : $end;
				continue;
			}

			// /* block comment */
			if ($char === '/' && $next === '*') {
				$end = strpos($sql, '*/', $i + 2);
				$end = $end === false ? $length : $end + 2;
				$current .= substr($sql, $i, $end - $i);
				$i = $end;
				continue;
			}

			// 'string', "identifier"
			if ($char === "'" || $char === '"') {
				// Backslash escapes only exist in E'...' strings
				$previous = $i > 0 ? $sql[$i - 1] : '';
				$backslash = $char === "'" && ($previous === 'E' || $previous === 'e') && !preg_match('/[A-Za-z0-9_]/', $i > 1 ? $sql[$i - 2] : '');
				$j = $i + 1;
				while ($j < $length) {
					if ($backslash && $sql[$j] === '\\') {
						$j += 2;
					} elseif ($sql[$j] === $char) {
						if (($sql[$j + 1] ?? '') === $char) {
							$j += 2; // doubled quote
						} else {
							$j++;
							break;
						}
					} else {
						$j++;
					}
				}
				$current .= substr($sql, $i, $j - $i);
				$hasCode = true;
				$i = $j;
				continue;
			}

			// Dollar quote: $$ ... $$ or $tag$ ... $tag$ (not inside identifiers like a$b)
			if ($char === '$' && !preg_match('/[A-Za-z0-9_$]/', $i > 0 ? $sql[$i - 1] : '')
				&& preg_match('/\G\$([A-Za-z_][A-Za-z0-9_]*)?\$/', $sql, $m, 0, $i)) {
				$tag = $m[0];
				$end = strpos($sql, $tag, $i + strlen($tag));
				$end = $end === false ? $length : $end + strlen($tag);
				$current .= substr($sql, $i, $end - $i);
				$hasCode = true;
				$i = $end;
				continue;
			}

			if ($char === ';') {
				if ($hasCode) $statements[] = trim($current);
				$current = '';
				$hasCode = false;
				$i++;
				continue;
			}

			$current .= $char;
			if (!ctype_space($char)) $hasCode = true;
			$i++;
		}

		if ($hasCode) $statements[] = trim($current);
		return $statements;
	}
}
