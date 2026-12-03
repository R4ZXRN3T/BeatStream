<?php
Api::parseMultipartBody();
Api::requireAdmin();

$label = LabelController::getByID(Api::param()) ?? Api::error("Label not found", 404);

// Every field is optional, omitted fields keep their current value. The description is cleared if sent empty.
$name = Api::has('name') ? Api::string('name', true) : $label->getName();
$currentDescriptionID = $label->getDescriptionID();
$description = Api::optionalText('description', $currentDescriptionID === null ? null : DescriptionController::getText($currentDescriptionID));

[$imageID, $uploaded] = Api::updatedImageID($label->getImageID());

// Clean up uploaded files if saving fails
$saved = false;
try {
	LabelController::updateLabel(new Label($label->getLabelID(), $name, null, $imageID), $description);
	$saved = true;
} finally {
	if (!$saved && $uploaded) ImageController::deleteIfUnused($imageID);
}

Api::json(LabelController::getByID($label->getLabelID()));
