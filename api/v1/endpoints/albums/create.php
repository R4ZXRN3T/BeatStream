<?php
$auth = Api::requireAccess();

$title = Api::string('title', true);
$artistIDs = Api::idList('artistIDs', true);
$songIDs = Api::idList('songIDs');
$releaseDate = Api::date('releaseDate', true);
$isSingle = Api::bool('isSingle', false);
$description = Api::string('description');
$labelID = Api::id('labelID');
$catalogNumber = Api::string('catalogNumber');
$imageFile = Api::file('image');
$imageID = Api::id('imageID');

Api::requireArtistOrAdmin($auth, $artistIDs);
if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile, true) : $imageID;

try {
	$albumID = AlbumController::insertAlbum(new Album(
		0, $title, $songIDs, [], $artistIDs, 0, 0, $releaseDate, null, $isSingle, $labelID, null, $catalogNumber, $imageID
	), $description);
} catch (Throwable $e) {
	if ($imageFile !== null) ImageController::deleteIfUnused($imageID);
	throw $e;
}

Api::success("Album created successfully", 201, ["albumID" => $albumID, "imageID" => $imageID]);
