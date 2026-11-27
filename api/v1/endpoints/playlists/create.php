<?php
$auth = Api::requireAccess();

$name = Api::string('name', true);
$songIDs = Api::intList('songIDs');
$creatorID = Api::int('creatorID') ?? $auth["userID"];
$imageFile = Api::file('image');
$imageID = Api::int('imageID');

if ($creatorID !== $auth["userID"] && !$auth["isAdmin"]) Api::error("Only admins can create playlists for other users", 403);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

try {
	$playlistID = PlaylistController::insertPlaylist(new Playlist(0, $name, $songIDs, 0, 0, $imageID, $creatorID, null));
} catch (Throwable $e) {
	if ($imageFile !== null) ImageController::deleteIfUnused($imageID);
	throw $e;
}

Api::success("Playlist created successfully", 201, ["playlistID" => $playlistID, "imageID" => $imageID]);
