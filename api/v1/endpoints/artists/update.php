<?php
Api::parseMultipartBody();
Api::requireAdmin();

$artist = ArtistController::getByID(Api::param()) ?? Api::error("Artist not found", 404);

// Every field is optional, omitted fields keep their current value. Optional fields sent empty are cleared.
$name = Api::has('name') ? Api::string('name', true) : $artist->getName();
$activeSince = Api::has('activeSince') ? Api::date('activeSince') : $artist->getActiveSince()?->format('Y-m-d');
$userID = Api::has('userID') ? Api::id('userID') : $artist->getUserID();
$currentDescriptionID = $artist->getDescriptionID();
$description = Api::optionalText('description', $currentDescriptionID === null ? null : DescriptionController::getText($currentDescriptionID));

[$imageID, $uploaded] = Api::updatedImageID($artist->getImageID());

// Clean up uploaded files if saving fails
$saved = false;
try {
	ArtistController::updateArtist(new Artist($artist->getArtistID(), $name, $activeSince, null, $imageID, $userID), $description);
	$saved = true;
} catch (InvalidArgumentException $e) {
	if (str_contains($e->getMessage(), "already has an artist profile")) Api::error($e->getMessage(), 409);
	throw $e;
} finally {
	if (!$saved && $uploaded) ImageController::deleteIfUnused($imageID);
}

Api::json(ArtistController::getByID($artist->getArtistID()));
