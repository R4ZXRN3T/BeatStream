<?php
$auth = Api::requireAccess();

$name = Api::string('name', true);
$userID = Api::id('userID') ?? $auth["userID"];
$description = Api::text('description');
$activeSince = Api::date('activeSince');
$imageFile = Api::file('image');
$imageID = Api::id('imageID');

if ($userID !== $auth["userID"] && !$auth["isAdmin"]) Api::error("Only admins can create artists for other users", 403);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

// Clean up uploaded files if saving fails
$saved = false;
try {
	$artistID = ArtistController::insertArtist(new Artist(0, $name, $activeSince, null, $imageID, $userID), $description);
	$saved = true;
} catch (InvalidArgumentException $e) {
	if (str_contains($e->getMessage(), "already has an artist profile")) Api::error($e->getMessage(), 409);
	throw $e;
} finally {
	if (!$saved && $imageFile !== null) ImageController::deleteIfUnused($imageID);
}

Api::success("Artist created successfully", 201, ["artistID" => $artistID, "imageID" => $imageID]);
