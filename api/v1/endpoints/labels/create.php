<?php
Api::requireAdmin();

$name = Api::string('name', true);
$description = Api::string('description');
$imageFile = Api::file('image');
$imageID = Api::int('imageID');

if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : $imageID;

try {
	$labelID = LabelController::insertLabel(new Label(0, $name, null, $imageID), $description);
} catch (Throwable $e) {
	if ($imageFile !== null) ImageController::deleteIfUnused($imageID);
	throw $e;
}

Api::success("Label created successfully", 201, ["labelID" => $labelID, "imageID" => $imageID]);
