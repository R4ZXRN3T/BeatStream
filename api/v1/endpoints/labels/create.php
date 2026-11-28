<?php
Api::requireAdmin();

$name = Api::string('name', true);
$description = Api::string('description');
$imageFile = Api::file('image');
$imageID = Api::id('imageID');

if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

// Clean up uploaded files if saving fails
$saved = false;
try {
	$labelID = LabelController::insertLabel(new Label(0, $name, null, $imageID), $description);
	$saved = true;
} finally {
	if (!$saved && $imageFile !== null) ImageController::deleteIfUnused($imageID);
}

Api::success("Label created successfully", 201, ["labelID" => $labelID, "imageID" => $imageID]);
