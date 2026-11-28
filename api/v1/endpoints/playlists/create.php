<?php
$auth = Api::requireAccess();

$name = Api::string('name', true);
$songIDs = Api::idList('songIDs');
$creatorID = Api::id('creatorID') ?? $auth["userID"];
$imageFile = Api::file('image');
$imageID = Api::id('imageID');

if ($creatorID !== $auth["userID"] && !$auth["isAdmin"]) Api::error("Only admins can create playlists for other users", 403);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

// Clean up uploaded files if saving fails
$saved = false;
try {
	$playlistID = PlaylistController::insertPlaylist(new Playlist(0, $name, $songIDs, 0, 0, $imageID, $creatorID, null));
	$saved = true;
} finally {
	if (!$saved && $imageFile !== null) ImageController::deleteIfUnused($imageID);
}

Api::success("Playlist created successfully", 201, ["playlistID" => $playlistID, "imageID" => $imageID]);
