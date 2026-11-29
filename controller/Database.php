<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/dbConnection.php";

/**
 * Thin helper around the shared PDO connection (PostgreSQL or MySQL/MariaDB, see DBConn).
 *
 * Parameter types are inferred automatically (int, bool, null, everything else as string),
 * so callers only pass the values: Database::fetchAll("SELECT ... WHERE id = ?", [$id]).
 *
 * Queries must run unchanged on both databases. Rules of thumb:
 *  - no ILIKE: LOWER(column) LIKE LOWER(?)
 *  - no NULLS FIRST/LAST: ORDER BY (column IS NULL) DESC, column
 *  - no database specific functions or INTERVAL literals: compute dates in PHP, use random() for random order
 *  - identifiers unquoted (no backticks or double quotes) and no reserved words as names ("user")
 *  - TRUE/FALSE for booleans, never 0/1
 *
 * PostgreSQL folds unquoted identifiers to lower case (songID -> songid). Result rows get their camelCase keys
 * back from COLUMN_NAMES, so new camelCase columns or aliases must be added there.
 */
final class Database
{
	/**
	 * Length of every generated primary key. IDs only use lowercase letters (enforced by the schema) and
	 * user input is lowercased (see normalizeID()), so 36^7 ≈ 78.4 billion possible IDs.
	 */
	public const ID_LENGTH = 7;
	private const ID_ALPHABET = "0123456789abcdefghijklmnopqrstuvwxyz";

	/** Every camelCase column name and alias that appears in result rows, see the class comment. */
	private const COLUMN_NAMES = [
		// columns
		"activeSince", "adminAccess", "albumID", "apiKey", "artistID", "artistIndex", "audioID", "bitDepth", "canExpire",
		"catalogNumber", "creatorID", "descriptionID", "expirationDate", "flacFilename", "hasAccess", "imageID", "isAdmin",
		"isArtist", "isSingle", "ISRC", "jpegImageName", "labelID", "largeName", "lyricsID", "opusFilename",
		"originalImageName", "pHash", "playlistID", "releaseDate", "sampleRate", "sha256Hash", "songID", "songIndex",
		"songLength", "thumbnailName", "userID", "userPassword",
		// aliases
		"creatorName", "labelName", "nextIndex",
	];

	private static int $transactionDepth = 0;
	/** @var callable[] */
	private static array $afterCommit = [];
	/** @var array<string, string>|null lower case => camelCase, built from COLUMN_NAMES */
	private static ?array $columnNameMap = null;

	/**
	 * Returns the first column of every row as a string.
	 * @return string[]
	 */
	public static function fetchIDs(string $sql, array $params = []): array
	{
		return array_map(fn(array $row) => (string)reset($row), self::fetchAll($sql, $params));
	}

	public static function fetchAll(string $sql, array $params = []): array
	{
		$rows = self::run($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
		if ($rows === []) return [];

		// All rows share the same keys, so map them once
		self::$columnNameMap ??= array_combine(array_map('strtolower', self::COLUMN_NAMES), self::COLUMN_NAMES);
		$keys = array_map(fn(string $key) => self::$columnNameMap[$key] ?? $key, array_keys($rows[0]));
		return array_map(fn(array $row) => array_combine($keys, $row), $rows);
	}

	private static function run(string $sql, array $params): PDOStatement
	{
		$stmt = self::conn()->prepare($sql);
		$isPostgres = self::isPostgres();

		foreach (array_values($params) as $i => $param) {
			// MySQL booleans are TINYINT(1), PostgreSQL does not compare BOOLEAN with integers
			if (is_bool($param) && !$isPostgres) $param = (int)$param;

			$stmt->bindValue($i + 1, $param, match (true) {
				is_bool($param) => PDO::PARAM_BOOL,
				is_int($param) => PDO::PARAM_INT,
				$param === null => PDO::PARAM_NULL,
				default => PDO::PARAM_STR,
			});
		}

		$stmt->execute();
		return $stmt;
	}

	public static function conn(): PDO
	{
		return DBConn::getConn();
	}

	public static function isPostgres(): bool
	{
		return self::conn()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
	}

	/**
	 * Random sort expression, the only function without a common name: ORDER BY " . Database::random() . "
	 */
	public static function random(): string
	{
		return self::isPostgres() ? "RANDOM()" : "RAND()";
	}

	/**
	 * Sorts NULLs like MySQL does on both databases (first when ascending, last when descending).
	 * $expression must be trusted SQL (never user input).
	 */
	public static function orderBy(string $expression, bool $descending = false): string
	{
		return $descending
			? "($expression IS NULL) ASC, $expression DESC"
			: "($expression IS NULL) DESC, $expression ASC";
	}

	/**
	 * Executes a statement and returns the number of affected rows.
	 */
	public static function execute(string $sql, array $params = []): int
	{
		return self::run($sql, $params)->rowCount();
	}

	public static function placeholders(int $count): string
	{
		return implode(",", array_fill(0, $count, "?"));
	}

	/**
	 * Generates a random unused primary key of ID_LENGTH lowercase alphanumeric characters
	 * (cryptographically secure, so IDs can not be guessed or enumerated). The tables do not use AUTO_INCREMENT.
	 * $table and $column must be trusted identifiers (never user input).
	 */
	public static function generateID(string $table, string $column): string
	{
		do {
			$id = self::randomID();
		} while (self::fetchOne("SELECT 1 FROM $table WHERE $column = ? LIMIT 1", [$id]) !== null);
		return $id;
	}

	/**
	 * A random ID without checking whether it is in use, see generateID().
	 */
	public static function randomID(): string
	{
		$maxIndex = strlen(self::ID_ALPHABET) - 1;
		$id = "";
		try {
			for ($i = 0; $i < self::ID_LENGTH; $i++) $id .= self::ID_ALPHABET[random_int(0, $maxIndex)];
		} catch (Random\RandomException $e) {
			// Only happens if the OS provides no secure random source
			throw new RuntimeException("No secure random source available: " . $e->getMessage(), 0, $e);
		}
		return $id;
	}

	public static function fetchOne(string $sql, array $params = []): ?array
	{
		return self::fetchAll($sql, $params)[0] ?? null;
	}

	/**
	 * Whether $value has the format of an ID (does not check that it exists). Uppercase is accepted,
	 * normalizeID() lowercases it before it is compared with the (always lowercase) IDs in the database.
	 */
	public static function isValidID(mixed $value): bool
	{
		return is_string($value) && preg_match("/^[0-9a-z]{" . self::ID_LENGTH . "}$/i", $value) === 1;
	}

	/**
	 * Lowercases an ID from user input, so it matches the IDs in the database (PostgreSQL compares case-sensitively).
	 */
	public static function normalizeID(string $id): string
	{
		return strtolower($id);
	}

	/**
	 * Runs $callback inside a transaction. Nested calls join the outer transaction,
	 * so controllers can call each other (e.g. deleteUser -> deleteArtist -> deleteSong).
	 */
	public static function transaction(callable $callback): mixed
	{
		$outermost = self::$transactionDepth === 0;
		if ($outermost) self::conn()->beginTransaction();
		self::$transactionDepth++;

		// finally instead of catch + rethrow, so the exception passes through unchanged
		$succeeded = false;
		try {
			$result = $callback();
			if ($outermost) self::conn()->commit();
			$succeeded = true;
		} finally {
			self::$transactionDepth--;
			if ($outermost && !$succeeded) {
				self::conn()->rollBack();
				self::$afterCommit = [];
			}
		}

		if ($outermost) {
			$tasks = self::$afterCommit;
			self::$afterCommit = [];
			foreach ($tasks as $task) $task();
		}
		return $result;
	}

	/**
	 * Queues work (e.g. deleting files) until the outermost transaction commits.
	 * Runs immediately when no transaction is active.
	 */
	public static function afterCommit(callable $task): void
	{
		if (self::$transactionDepth === 0) {
			$task();
		} else {
			self::$afterCommit[] = $task;
		}
	}
}
