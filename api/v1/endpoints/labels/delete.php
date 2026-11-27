<?php
Api::requireAdmin();
$id = Api::param();
if (!LabelController::idExists($id)) Api::error("Label not found", 404);
LabelController::deleteLabel($id);
Api::success("Label deleted successfully");
