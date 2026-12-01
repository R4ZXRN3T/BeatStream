<?php
Api::parseMultipartBody();

require __DIR__ . '/_owner.php';
/** @var Playlist $playlist set by _owner.php */

// Liked Music keeps its name and image, only its songs and visibility can change
if ($playlist->isLikes() && (Api::string('name') !== null || Api::file('image') !== null || Api::id('imageID') !== null || Api::bool('removeImage', false))) {
	Api::error("The name and image of " . PlaylistController::LIKES_NAME . " can't be changed");
}

// Every field is optional, omitted fields keep their current value
$name = Api::string('name') ?? $playlist->getName();
$songIDs = Api::input('songIDs') === null ? $playlist->getSongIDs() : Api::idList('songIDs');
$isPublic = Api::bool('isPublic', $playlist->isPublic());
$imageFile = Api::file('image');
$imageID = Api::id('imageID');
$removeImage = Api::bool('removeImage', false);

if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);
foreach ($songIDs as $songID) {
	if (!SongController::idExists($songID)) Api::error("Song $songID not found", 404);
}

if ($imageFile !== null) $imageID = ImageController::insertImage($imageFile);
elseif ($imageID === null) $imageID = $removeImage ? null : $playlist->getImageID();

// Clean up uploaded files if saving fails
$saved = false;
try {
	PlaylistController::updatePlaylist(new Playlist(
		$playlist->getPlaylistID(), $name, $songIDs, 0, 0, $imageID, $playlist->getCreatorID(), null, $isPublic, $playlist->getKind()
	));
	$saved = true;
} finally {
	if (!$saved && $imageFile !== null && $imageID !== $playlist->getImageID()) ImageController::deleteIfUnused($imageID);
}

Api::success("Playlist updated successfully", 200, ["playlistID" => $playlist->getPlaylistID(), "imageID" => $imageID, "isPublic" => $isPublic]);
