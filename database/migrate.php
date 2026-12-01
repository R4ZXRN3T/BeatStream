<?php
/**
 * Creates the BeatStream database if it does not exist and applies the pending migrations in database/migrations
 * (see database/migrations/README.md). Connects with the DB_* environment variables like the application.
 *
 * The Docker images run this on every start before PHP-FPM (BEATSTREAM_AUTO_MIGRATE=0 turns that off).
 *
 * Usage:
 *   php database/migrate.php                       apply all pending migrations
 *   php database/migrate.php --status              list applied and pending migrations, change nothing
 *   php database/migrate.php --wait=60             wait up to 60 s for the database server (default: 0)
 *   php database/migrate.php --no-create-database  fail instead of creating a missing database
 *
 * Exit codes: 0 = success (--status: up to date), 1 = error, 2 = --status: migrations pending, 64 = usage error
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	echo "This script must be run from the command line.\n";
	exit(1);
}

// globals.php (includeController() etc.) is not auto-prepended on the CLI. PHP migrations may use the Database helpers.
if (!function_exists('includeController')) require_once dirname(__DIR__) . '/globals.php';
if (!isset($GLOBALS['PROJECT_ROOT_DIR']) || $GLOBALS['PROJECT_ROOT_DIR'] === '' || !is_dir($GLOBALS['PROJECT_ROOT_DIR'] . '/controller')) {
	$GLOBALS['PROJECT_ROOT_DIR'] = dirname(__DIR__);
}
includeController(ControllerType::DATABASE);
require_once __DIR__ . '/Migrator.php';

$status = false;
$wait = 0;
$createDatabase = true;
foreach (array_slice($argv, 1) as $arg) {
	if ($arg === '--status') {
		$status = true;
	} elseif (preg_match('/^--wait=(\d+)$/', $arg, $matches)) {
		$wait = (int)$matches[1];
	} elseif ($arg === '--no-create-database') {
		$createDatabase = false;
	} else {
		fwrite(STDERR, "Usage: php database/migrate.php [--status] [--wait=SECONDS] [--no-create-database]\n");
		exit($arg === '--help' || $arg === '-h' ? 0 : 64);
	}
}

$log = static function (string $message): void {
	echo "[migrate] ", $message, "\n";
};

try {
	$config = DBConn::config();
	$pdo = Migrator::connect($config, $wait, $createDatabase && !$status, $log);
	$migrator = new Migrator($pdo, Migrator::DIRECTORY, $log);

	if (!$status) {
		$migrator->migrate();
		exit(0);
	}

	$available = $migrator->available();
	$applied = $migrator->applied();
	echo "Database '{$config['name']}' on {$config['host']}:{$config['port']}\n";
	$all = $available + $applied;
	ksort($all);
	foreach ($all as $version => $migration) {
		$state = match (true) {
			!isset($applied[$version]) => "pending",
			!isset($available[$version]) => "applied {$applied[$version]['appliedAt']}, file missing",
			$applied[$version]['checksum'] !== $available[$version]['checksum'] => "applied {$applied[$version]['appliedAt']}, file changed since",
			default => "applied {$applied[$version]['appliedAt']}",
		};
		printf("  %04d  %-45s %s\n", $version, $migration['name'], $state);
	}
	$pending = count(array_diff_key($available, $applied));
	echo $pending === 0 ? "Up to date.\n" : "$pending pending migration(s).\n";
	exit($pending === 0 ? 0 : 2);
} catch (Throwable $e) {
	fwrite(STDERR, "[migrate] ERROR: " . $e->getMessage() . "\n");
	exit(1);
}
