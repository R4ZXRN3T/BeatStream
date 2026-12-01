<?php
/** isPublic defaults to false (only the creator and admins can see the playlist). */
$auth = Api::requireAccess();

$name = Api::string('name', true);
$songIDs = Api::idList('songIDs');
$creatorID = Api::id('creatorID') ?? $auth["userID"];
$isPublic = Api::bool('isPublic', false);
$imageFile = Api::file('image');
$imageID = Api::id('imageID');

if ($creatorID !== $auth["userID"] && !$auth["isAdmin"]) Api::error("Only admins can create playlists for other users", 403);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

// Clean up uploaded files if saving fails
$saved = false;
try {
	$playlistID = PlaylistController::insertPlaylist(new Playlist('', $name, $songIDs, 0, 0, $imageID, $creatorID, null, $isPublic));
	$saved = true;
} finally {
	if (!$saved && $imageFile !== null) ImageController::deleteIfUnused($imageID);
}

Api::success("Playlist created successfully", 201, ["playlistID" => $playlistID, "imageID" => $imageID]);
