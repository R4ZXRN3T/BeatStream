<?php
/**
 * Loudness and waveform for the player (volume normalization, waveform seek bar), see AudioAnalysis.
 * Audio uploaded before the analysis existed is analyzed on the first request (about a second).
 */
Api::requireAccess();

try {
	$analysis = AudioController::getAnalysis(Api::param());
} catch (RuntimeException $e) {
	error_log("Audio analysis failed: " . $e->getMessage());
	Api::error("The audio could not be analyzed", 500);
}
if ($analysis === null) Api::error("Audio not found", 404);

// The FLAC Max file of an audio never changes, neither does its analysis
header('Cache-Control: private, max-age=604800');
Api::json($analysis);
