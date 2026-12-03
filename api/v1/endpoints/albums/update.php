<?php
Api::parseMultipartBody();
Api::requireAdmin();

$album = AlbumController::getByID(Api::param()) ?? Api::error("Album not found", 404);

// Every field is optional, omitted fields keep their current value. Optional fields sent empty are cleared.
$title = Api::has('title') ? Api::string('title', true) : $album->getTitle();
$artistIDs = Api::has('artistIDs') ? Api::idList('artistIDs', true) : $album->getArtistIDs();
$songIDs = Api::has('songIDs') ? Api::idList('songIDs') : $album->getSongIDs();
$releaseDate = Api::has('releaseDate') ? Api::date('releaseDate', true) : $album->getReleaseDate()?->format('Y-m-d');
$isSingle = Api::bool('isSingle', $album->isSingle());
$labelID = Api::has('labelID') ? Api::id('labelID') : $album->getLabelID();
$catalogNumber = Api::has('catalogNumber') ? Api::string('catalogNumber') : $album->getCatalogNumber();
$currentDescriptionID = $album->getDescriptionID();
$description = Api::optionalText('description', $currentDescriptionID === null ? null : DescriptionController::getText($currentDescriptionID));

[$imageID, $uploaded] = Api::updatedImageID($album->getImageID(), true);

// Clean up uploaded files if saving fails
$saved = false;
try {
	AlbumController::updateAlbum(new Album(
		$album->getAlbumID(), $title, $songIDs, [], $artistIDs, 0, 0, $releaseDate, null, $isSingle, $labelID, null, $catalogNumber, $imageID
	), $description);
	$saved = true;
} finally {
	if (!$saved && $uploaded) ImageController::deleteIfUnused($imageID);
}

Api::json(AlbumController::getByID($album->getAlbumID()));
