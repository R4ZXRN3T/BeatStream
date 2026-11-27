<?php
Api::requireAccess();

$descriptionID = Api::param();
$description = DescriptionController::getText($descriptionID) ?? Api::error("Description not found", 404);
Api::json(["descriptionID" => $descriptionID, "description" => $description]);
