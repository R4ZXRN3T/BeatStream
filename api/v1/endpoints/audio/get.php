<?php
/** ?format=opus (default) | flac */
Api::requireAccess();

$format = AudioFormat::tryFrom(strtolower(Api::string('format') ?? (($download ?? false) ? 'flac' : 'opus')))
	?? Api::error("Invalid format parameter. Allowed: " . implode(", ", array_map(fn($f) => $f->value, AudioFormat::cases())));
$audio = AudioController::getAudio(Api::param()) ?? Api::error("Audio not found", 404);
$path = AudioController::getFilePath($audio, $format) ?? Api::error("Audio is not available as $format->value", 404);

$downloadName = null;
if ($download ?? false) {
	$songID = Database::fetchOne("SELECT songID FROM song WHERE audioID = ? LIMIT 1", [$audio->getAudioID()])["songID"] ?? null;
	$song = $songID === null ? null : SongController::getSongByID((string)$songID);
	$downloadName = ($song === null ? "audio-{$audio->getAudioID()}" : implode(", ", $song->getArtists()) . " - " . $song->getTitle()) . "." . $format->value;
}

Api::sendFile($path, $format->mimeType(), $downloadName);
