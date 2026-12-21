<?php
/**
 * Uploads a song. Two optional parameters for songs that may already exist in another quality:
 *   checkDuplicates=true: if the audio is the same recording as existing songs (Chromaprint fingerprint, see
 *     AudioController::findDuplicates()), nothing is saved and the response is 409 with "duplicates" (the songs and
 *     how similar they are) and "upload" (bit depth, sample rate and quality check of the upload). The client then
 *     sends the request again, without checkDuplicates or with replaceSongID.
 *   replaceSongID: instead of creating a song, the audio of this song is replaced by the upload. Everything else of
 *     the song stays (plays, likes, playlists), the other fields of the request are ignored.
 */
$auth = Api::requireAccess();

$replaceSongID = Api::id('replaceSongID');
if ($replaceSongID !== null) {
	$song = SongController::getSongByID($replaceSongID) ?? Api::error("Song not found", 404);
	Api::requireArtistOrAdmin($auth, $song->getArtistIDs());
	$audio = AudioController::insertAudio(Api::file('audio', true));

	$saved = false;
	try {
		SongController::replaceAudio($replaceSongID, $audio['audioID'], $audio['duration']);
		$saved = true;
	} finally {
		if (!$saved) Database::transaction(fn() => AudioController::deleteAudio($audio['audioID']));
	}
	Api::success("The audio of \"{$song->getTitle()}\" was replaced", 200,
		["songID" => $replaceSongID, "audioID" => $audio['audioID'], "replaced" => true]);
}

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

if (Api::bool('checkDuplicates', false)) {
	$check = AudioController::findUploadDuplicates($audioFile);
	if ($check['duplicates'] !== []) {
		Api::json(["success" => false, "error" => "This song seems to exist already", ...$check], 409);
	}
}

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
