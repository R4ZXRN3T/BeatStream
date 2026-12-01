<?php
/**
 * BeatStream audio analysis (CLI)
 *
 * Measures loudness and waveform (see Converter::analyze()) of every audio that was not analyzed yet, i.e. audio
 * uploaded before the analysis existed. Without this, the player analyzes such audio on its first play, which delays
 * the waveform and volume normalization of that play by about a second.
 *
 * Usage:
 *   php tools/analyze_audio.php           (analyze audio without analysis)
 *   php tools/analyze_audio.php --all     (analyze every audio again)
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
includeController(ControllerType::AUDIO_CONTROLLER);

$all = in_array('--all', array_slice($argv, 1), true);
$rows = Database::fetchAll("SELECT * FROM audio" . ($all ? "" : " WHERE waveform IS NULL") . " ORDER BY audioID");
$total = count($rows);
echo "$total audio file(s) to analyze\n";

$failed = 0;
foreach ($rows as $index => $row) {
	$audio = Audio::fromRow($row);
	$prefix = sprintf("[%d/%d] %s", $index + 1, $total, $audio->getAudioID());
	try {
		$analysis = AudioController::analyze($audio);
		$loudness = $analysis->getLoudness();
		echo "$prefix: " . ($loudness === null ? "loudness unknown" : sprintf("%.1f LUFS", $loudness)) . "\n";
	} catch (Throwable $e) {
		$failed++;
		fwrite(STDERR, "$prefix: FAILED - {$e->getMessage()}\n");
	}
}

echo "Done, " . ($total - $failed) . " analyzed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
