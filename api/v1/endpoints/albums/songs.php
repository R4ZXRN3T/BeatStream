<?php
Api::requireAccess();
$albumID = Api::param();
if (!AlbumController::idExists($albumID)) Api::error("Album not found", 404);
Api::json(SongController::getAlbumSongs($albumID));
