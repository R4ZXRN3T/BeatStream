<?php
$auth = Api::requireAccess();

$name = Api::string('name', true);
$userID = Api::int('userID') ?? $auth["userID"];
$description = Api::string('description');
$activeSince = Api::date('activeSince');
$imageFile = Api::file('image');
$imageID = Api::int('imageID');

if ($userID !== $auth["userID"] && !$auth["isAdmin"]) Api::error("Only admins can create artists for other users", 403);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

try {
	$artistID = ArtistController::insertArtist(new Artist(0, $name, $activeSince, null, $imageID, $userID), $description);
} catch (Throwable $e) {
	if ($imageFile !== null) ImageController::deleteIfUnused($imageID);
	throw $e;
}

Api::success("Artist created successfully", 201, ["artistID" => $artistID, "imageID" => $imageID]);
