<?php
/**
 * BeatStream periodic cleanup (CLI, e.g. from cron)
 *
 *  1) Deletes songs and albums without any credited artist (via SongController/AlbumController,
 *     so album/playlist links, lengths and their audio/images are cleaned up too).
 *  2) Deletes API keys that expired more than 30 days ago.
 *  3) Deletes `image` rows no song/album/user/playlist/artist/label references and `audio` rows no song references
 *     (including their files).
 *  4) Deletes expired chunked uploads (UploadController).
 *  5) Runs the orphaned media file cleanup (tools/cleanup_media.php).
 *  6) Deletes listens that were started but never completed (PlayController::LISTEN_EXPIRY_SECONDS).
 *  7) Submits plays waiting for ListenBrainz/Last.fm whose next attempt is due (IntegrationController), only with
 *     --apply. Users' own plays retry them too, run this regularly so they also go out when someone stops listening.
 *
 * Default is a dry run that only reports what would happen.
 *
 * Usage:
 *   php cleanupJob.php            (dry run)
 *   php cleanupJob.php --apply    (actually delete)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	echo "This script must be run from the command line.\n";
	exit(1);
}

// globals.php (includeController() etc.) is not auto-prepended on the CLI.
if (!function_exists('includeController')) require_once __DIR__ . '/globals.php';
if (!isset($GLOBALS['PROJECT_ROOT_DIR']) || $GLOBALS['PROJECT_ROOT_DIR'] === '' || !is_dir($GLOBALS['PROJECT_ROOT_DIR'] . '/controller')) {
	$GLOBALS['PROJECT_ROOT_DIR'] = __DIR__;
}
includeController(ControllerType::DATABASE);
includeController(ControllerType::SONG_CONTROLLER);
includeController(ControllerType::ALBUM_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeController(ControllerType::AUDIO_CONTROLLER);
includeController(ControllerType::UPLOAD_CONTROLLER);
includeController(ControllerType::PLAY_CONTROLLER);
includeController(ControllerType::INTEGRATION_CONTROLLER);
require_once $GLOBALS['PROJECT_ROOT_DIR'] . '/tools/cleanup_media.php';

$apply = false;
foreach (array_slice($argv, 1) as $arg) {
	if ($arg === '--apply') {
		$apply = true;
	} elseif ($arg === '--dry-run') {
		$apply = false;
	} else {
		fwrite(STDERR, "Usage: php cleanupJob.php [--apply]   (default: dry run)\n");
		exit($arg === '--help' || $arg === '-h' ? 0 : 64);
	}
}

$mode = $apply ? 'Deleted' : 'Would delete';

$songIDs = Database::fetchIDs("SELECT songID FROM song WHERE songID NOT IN (SELECT songID FROM releases_song)");
$albumIDs = Database::fetchIDs("SELECT albumID FROM album WHERE albumID NOT IN (SELECT albumID FROM releases_album)");
// Computed in PHP like the stored expiration dates (ApiController), and portable across databases
$keyCutoff = date('Y-m-d H:i:s', strtotime('-30 days'));
$expiredKeys = (int)Database::fetchOne("SELECT COUNT(*) AS n FROM api_key WHERE canExpire = TRUE AND expirationDate < ?", [$keyCutoff])['n'];

if ($apply) {
	Database::transaction(function () use ($songIDs, $albumIDs, $keyCutoff) {
		foreach ($songIDs as $songID) SongController::deleteSong($songID);
		foreach ($albumIDs as $albumID) AlbumController::deleteAlbum($albumID);
		Database::execute("DELETE FROM api_key WHERE canExpire = TRUE AND expirationDate < ?", [$keyCutoff]);
	});
}

echo "$mode " . count($songIDs) . " song(s) without artist" . ($songIDs ? ": " . implode(', ', $songIDs) : "") . "\n";
echo "$mode " . count($albumIDs) . " album(s) without artist" . ($albumIDs ? ": " . implode(', ', $albumIDs) : "") . "\n";
echo "$mode $expiredKeys expired API key(s)\n";

// Media rows nothing references anymore (after the deletions above when applying).
$unusedImageIDs = Database::fetchIDs("
	SELECT imageID FROM image
	WHERE imageID NOT IN (SELECT imageID FROM song WHERE imageID IS NOT NULL)
	AND imageID NOT IN (SELECT imageID FROM album WHERE imageID IS NOT NULL)
	AND imageID NOT IN (SELECT imageID FROM users WHERE imageID IS NOT NULL)
	AND imageID NOT IN (SELECT imageID FROM playlist WHERE imageID IS NOT NULL)
	AND imageID NOT IN (SELECT imageID FROM artist WHERE imageID IS NOT NULL)
	AND imageID NOT IN (SELECT imageID FROM label WHERE imageID IS NOT NULL)");
$unusedAudioIDs = Database::fetchIDs("SELECT audioID FROM audio WHERE audioID NOT IN (SELECT audioID FROM song WHERE audioID IS NOT NULL)");

if ($apply) {
	// The controllers re-check the references and delete the files after the commit.
	Database::transaction(function () use ($unusedImageIDs, $unusedAudioIDs) {
		foreach ($unusedImageIDs as $imageID) ImageController::deleteIfUnused($imageID);
		foreach ($unusedAudioIDs as $audioID) AudioController::deleteAudio($audioID);
	});
}

echo "$mode " . count($unusedImageIDs) . " unreferenced image(s) and " . count($unusedAudioIDs) . " unreferenced audio file set(s)\n";

echo "$mode " . UploadController::deleteExpired($apply) . " expired chunked upload(s)\n";

$stats = cleanupMedia($apply);

echo "$mode " . PlayController::deleteExpiredListens($apply) . " expired listen(s)
";

if ($apply) {
	$scrobbles = ['sent' => 0, 'retry' => 0, 'dropped' => 0];
	// In batches, until nothing is due anymore (failed entries are pushed into the future, so this ends)
	do {
		$batch = IntegrationController::processQueue();
		foreach ($batch as $key => $count) $scrobbles[$key] += $count;
	} while (array_sum($batch) > 0);
	echo "Scrobbles: {$scrobbles['sent']} submitted, {$scrobbles['retry']} failed and will be retried, {$scrobbles['dropped']} given up
";
} else {
	$queued = (int)Database::fetchOne("SELECT COUNT(*) AS n FROM scrobble_queue")['n'];
	echo "Would submit the due ones of $queued queued scrobble(s)
";
}

echo $apply ? "Cleanup job completed successfully.\n" : "Dry run finished, run with --apply to delete.\n";
exit($stats['failed'] > 0 ? 2 : 0);
