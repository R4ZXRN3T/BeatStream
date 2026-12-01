<?php
/**
 * ?format=opus-high (default) | opus-medium | opus-low | flac-normal | flac-max (old names: opus, flac).
 * A missing file is replaced by the closest available format (see AudioFormat::fallbacks()),
 * the X-Audio-Format response header names the delivered one.
 */
Api::requireAccess();

$formatName = Api::string('format');
$format = $formatName === null
	? (($download ?? false) ? AudioFormat::FLAC_MAX : AudioFormat::OPUS_HIGH)
	: (AudioFormat::fromName($formatName) ?? Api::error("Invalid format parameter. Allowed: " . implode(", ", array_map(fn($f) => $f->value, AudioFormat::cases()))));
$audio = AudioController::getAudio(Api::param()) ?? Api::error("Audio not found", 404);
$delivered = $audio->resolveFormat($format) ?? Api::error("Audio is not available as $format->value", 404);

$downloadName = null;
if ($download ?? false) {
	$songID = Database::fetchOne("SELECT songID FROM song WHERE audioID = ? LIMIT 1", [$audio->getAudioID()])["songID"] ?? null;
	$song = $songID === null ? null : SongController::getSongByID((string)$songID);
	$downloadName = ($song === null ? "audio-{$audio->getAudioID()}" : implode(", ", $song->getArtists()) . " - " . $song->getTitle()) . "." . $delivered->extension();
}

header('X-Audio-Format: ' . $delivered->value);
// A fallback is only temporary (e.g. until the missing format is created again), so it must not be cached for good
Api::sendFile(AudioController::getFilePath($audio, $delivered), $delivered->mimeType(), $downloadName, $audio->storedFormat($format) !== null);
