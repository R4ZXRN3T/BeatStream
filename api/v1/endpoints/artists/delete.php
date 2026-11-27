<?php
Api::requireAdmin();
$id = Api::param();
if (!ArtistController::idExists($id)) Api::error("Artist not found", 404);
ArtistController::deleteArtist($id);
Api::success("Artist deleted successfully");
