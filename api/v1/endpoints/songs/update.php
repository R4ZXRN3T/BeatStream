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

// Clean up uploaded files if saving fails
$saved = false;
try {
	SongController::updateSong(new Song(
		$song->getSongID(), $title, [], $artistIDs, $genre, $releaseDate, $song->getSongLength(), $song->getAudioID(), $imageID, $isrc
	), $lyrics);
	$saved = true;
} finally {
	if (!$saved && $uploaded) ImageController::deleteIfUnused($imageID);
}

Api::json(SongController::getSongByID($song->getSongID()));
