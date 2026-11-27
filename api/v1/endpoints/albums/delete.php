<?php
Api::requireAdmin();
$id = Api::param();
if (!AlbumController::idExists($id)) Api::error("Album not found", 404);
AlbumController::deleteAlbum($id);
Api::success("Album deleted successfully");
