<?php
/**
 * BeatStream media cleanup (CLI)
 *
 * Compares the stored media files with the `image` and `audio` tables:
 *  1) ALWAYS warns about files that are referenced in the DB but missing on disk.
 *  2) Lists files on disk that no `image`/`audio` row references (orphans).
 *     They are only deleted with --delete, the default is a dry run.
 *
 * Only these directories are scanned (flat, no recursion):
 *   images/large, images/thumbnail, images/jpeg, images/original, audio/flac, audio/opus
 * Static assets directly in images/ (logos, default*.webp), the old images/{song,album,artist,playlist,user}
 * folders and images2/ / audio2/ are never touched.
 *
 * Usage:
 *   php tools/cleanup_media.php            (dry run)
 *   php tools/cleanup_media.php --delete   (actually delete orphaned files)
 *
 * Unreferenced `image`/`audio` rows are handled by cleanupJob.php (which also calls cleanupMedia()).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	http_response_code(400);
	echo "This script must be run from the command line.\n";
	exit(1);
}

// globals.php (includeController() etc.) is not auto-prepended on the CLI.
if (!function_exists('includeController')) require_once dirname(__DIR__) . '/globals.php';
if (!isset($GLOBALS['PROJECT_ROOT_DIR']) || $GLOBALS['PROJECT_ROOT_DIR'] === '' || !is_dir($GLOBALS['PROJECT_ROOT_DIR'] . '/controller')) {
	$GLOBALS['PROJECT_ROOT_DIR'] = dirname(__DIR__);
}
includeController(ControllerType::DATABASE);

/** Media directory (relative to the project root) => [table, column]. */
const MEDIA_DIRECTORIES = [
	'images/large' => ['image', 'largeName'],
	'images/thumbnail' => ['image', 'thumbnailName'],
	'images/jpeg' => ['image', 'jpegImageName'],
	'images/original' => ['image', 'originalImageName'],
	'audio/flac' => ['audio', 'flacFilename'],
	'audio/opus' => ['audio', 'opusFilename'],
];

/** File names inside the media directories that are never orphans. */
const IGNORED_FILE_NAMES = ['! placeholder', '.gitkeep', '.htaccess'];

function isSafeDbFilename(string $name): bool
{
	// DB should store a bare filename, not a path.
	return $name !== '' && !str_contains($name, '/') && !str_contains($name, '\\') && !str_contains($name, '..');
}

/**
 * @return array<string, array<string, list<string>>> directory => [file name => list of "table.id"]
 */
function getDbReferencedFiles(): array
{
	$refs = array_fill_keys(array_keys(MEDIA_DIRECTORIES), []);
	$idColumns = ['image' => 'imageID', 'audio' => 'audioID'];

	foreach (MEDIA_DIRECTORIES as $directory => [$table, $column]) {
		$idColumn = $idColumns[$table];
		foreach (Database::fetchAll("SELECT `$idColumn` AS id, `$column` AS name FROM `$table` WHERE `$column` IS NOT NULL AND `$column` <> ''") as $row) {
			$name = trim((string)$row['name']);
			if (!isSafeDbFilename($name)) {
				fwrite(STDERR, "Invalid DB filename (skipping): $table.{$row['id']}.$column=$name\n");
				continue;
			}
			$refs[$directory][$name][] = "$table.{$row['id']}";
		}
	}
	return $refs;
}

/**
 * @return array<string, list<string>> directory => file names on disk
 */
function scanMediaFiles(string $projectRoot): array
{
	$found = [];
	foreach (array_keys(MEDIA_DIRECTORIES) as $directory) {
		$found[$directory] = [];
		$absolute = $projectRoot . '/' . $directory;
		if (!is_dir($absolute)) continue;

		// Refuse to follow a symlinked media directory somewhere else (e.g. into images2/ or audio2/).
		if (realpath($absolute) !== realpath($projectRoot) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $directory)) {
			fwrite(STDERR, "SKIPPING $directory: it resolves to " . realpath($absolute) . "\n");
			continue;
		}

		foreach (new DirectoryIterator($absolute) as $file) {
			if ($file->isDot() || !$file->isFile() || $file->isLink()) continue;
			$name = $file->getFilename();
			if (in_array($name, IGNORED_FILE_NAMES, true)) continue;
			$found[$directory][] = $name;
		}
		sort($found[$directory]);
	}
	return $found;
}

/**
 * Warns about missing files and lists (or deletes) orphaned files.
 *
 * @param bool $delete false = dry run
 * @param bool $force also delete when a table has no references at all (normally a sign of a wrong DB/config)
 * @return array{missing: int, orphans: int, deleted: int, failed: int}
 */
function cleanupMedia(bool $delete, bool $force = false): array
{
	$projectRoot = rtrim($GLOBALS['PROJECT_ROOT_DIR'], '/');
	$dbRefs = getDbReferencedFiles();
	$diskFiles = scanMediaFiles($projectRoot);
	$stats = ['missing' => 0, 'orphans' => 0, 'deleted' => 0, 'failed' => 0];

	// 1) Always warn about missing referenced files
	foreach ($dbRefs as $directory => $files) {
		foreach ($files as $name => $sources) {
			if (!is_file("$projectRoot/$directory/$name")) {
				$stats['missing']++;
				fwrite(STDERR, "MISSING: $directory/$name (referenced by " . implode(', ', $sources) . ")\n");
			}
		}
	}

	// 2) Orphans: exist on disk but not referenced
	foreach ($diskFiles as $directory => $names) {
		$orphans = array_values(array_filter($names, static fn(string $name) => !isset($dbRefs[$directory][$name])));
		if ($orphans === []) continue;
		$stats['orphans'] += count($orphans);

		$safetyStop = $delete && !$force && $dbRefs[$directory] === [];
		if (!$delete || $safetyStop) {
			echo ($delete ? "NOT deleting" : "Dry-run: would delete") . " from $directory (" . count($orphans) . "):\n";
			foreach ($orphans as $name) echo "  $directory/$name\n";
			if ($safetyStop) fwrite(STDERR, "  Refusing to empty $directory: the DB references no file in it at all (wrong database?). Use --force to override.\n");
			continue;
		}

		foreach ($orphans as $name) {
			$path = "$projectRoot/$directory/$name";
			if (!is_file($path)) continue;
			if (@unlink($path)) {
				$stats['deleted']++;
				echo "DELETED: $directory/$name\n";
			} else {
				$stats['failed']++;
				fwrite(STDERR, "FAILED TO DELETE: $directory/$name\n");
			}
		}
	}

	echo sprintf(
		"Media cleanup: %d orphaned file(s)%s, %d missing file(s).\n",
		$stats['orphans'],
		$delete ? ", deleted {$stats['deleted']}, failures {$stats['failed']}" : " (dry run, use --delete to remove)",
		$stats['missing']
	);
	return $stats;
}

// Run only when executed directly (cleanupJob.php includes this file for cleanupMedia()).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
	$delete = false;
	$force = false;
	foreach (array_slice($argv, 1) as $arg) {
		match ($arg) {
			'--delete' => $delete = true,
			'--dry-run' => $delete = false,
			'--force' => $force = true,
			'--help', '-h' => exit("Usage: php tools/cleanup_media.php [--delete] [--force]\n  (default: dry run)\n"),
			default => (function () use ($arg) {
				fwrite(STDERR, "Unknown argument: $arg\n");
				exit(64);
			})(),
		};
	}

	Database::conn()->set_charset('utf8mb4');
	$stats = cleanupMedia($delete, $force);

	// Exit non-zero if we have missing refs or delete failures
	exit($stats['missing'] > 0 || $stats['failed'] > 0 ? 2 : 0);
}
