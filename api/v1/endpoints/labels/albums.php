<?php
Api::requireAccess();
$labelID = Api::param();
if (!LabelController::idExists($labelID)) Api::error("Label not found", 404);
Api::json(AlbumController::getLabelAlbums($labelID, ...Api::listOptions(AlbumController::class, "releasedate", "DESC")));
