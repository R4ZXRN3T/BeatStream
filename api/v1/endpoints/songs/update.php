<?php
Api::parseMultipartBody();
Api::requireAdmin();

$song = SongController::getSongByID(Api::param()) ?? Api::error("Song not found", 404);

// Every field is optional, omitted fields keep their current value. Optional fields sent empty are cleared.
$title = Api::has('title') ? Api::string('title', true) : $song->getTitle();
$artistIDs = Api::has('artistIDs') ? Api::idList('artistIDs', true) : $song->getArtistIDs();
$genre = Api::has('genre') ? Api::string('genre', true) : $song->getGenre();
$releaseDate = Api::has('releaseDate') ? Api::date('releaseDate', true) : $song->getReleaseDate()?->format('Y-m-d');
$isrc = Api::has('isrc') ? Api::string('isrc') : $song->getIsrc();
$currentLyricsID = $song->getLyricsID();
$lyrics = Api::optionalText('lyrics', $currentLyricsID === null ? null : LyricsController::getText($currentLyricsID));

[$imageID, $uploaded] = Api::updatedImageID($song->getImageID(), true);
// Optional new audio file (e.g. a higher quality version), see SongController::replaceAudio()
$audioFile = Api::file('audio');
$audio = $audioFile === null ? null : AudioController::insertAudio($audioFile);

// Clean up uploaded files if saving fails
$saved = false;
try {
	Database::transaction(function () use ($song, $title, $artistIDs, $genre, $releaseDate, $imageID, $isrc, $lyrics, $audio) {
		SongController::updateSong(new Song(
			$song->getSongID(), $title, [], $artistIDs, $genre, $releaseDate, $song->getSongLength(), $song->getAudioID(), $imageID, $isrc
		), $lyrics);
		if ($audio !== null) SongController::replaceAudio($song->getSongID(), $audio['audioID'], $audio['duration']);
	});
	$saved = true;
} finally {
	if (!$saved && $uploaded) ImageController::deleteIfUnused($imageID);
	if (!$saved && $audio !== null) Database::transaction(fn() => AudioController::deleteAudio($audio['audioID']));
}

Api::json(SongController::getSongByID($song->getSongID()));
