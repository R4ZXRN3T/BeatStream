<?php
$auth = Api::requireAccess();

$title = Api::string('title', true);
$artistIDs = Api::idList('artistIDs', true);
$genre = Api::string('genre', true);
$releaseDate = Api::date('releaseDate', true);
$isrc = Api::string('isrc');
$lyrics = Api::string('lyrics');
$audioFile = Api::file('audio', true);
$imageFile = Api::file('image');
$imageID = Api::id('imageID');

Api::requireArtistOrAdmin($auth, $artistIDs);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile, true) : $imageID;
$audio = AudioController::insertAudio($audioFile);

// Clean up uploaded files if saving fails
$saved = false;
try {
	$songID = SongController::insertSong(new Song(
		0, $title, [], $artistIDs, $genre, $releaseDate, $audio['duration'], $audio['audioID'], $imageID, $isrc
	), $lyrics);
	$saved = true;
} finally {
	if (!$saved) {
		// Don't leave the converted files behind
		Database::transaction(function () use ($audio, $imageID, $imageFile) {
			AudioController::deleteAudio($audio['audioID']);
			if ($imageFile !== null) ImageController::deleteIfUnused($imageID);
		});
	}
}

Api::success("Song created successfully", 201, ["songID" => $songID, "audioID" => $audio['audioID'], "imageID" => $imageID]);
