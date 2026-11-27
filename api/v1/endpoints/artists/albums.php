<?php
Api::requireAccess();
$artistID = Api::param();
if (!ArtistController::idExists($artistID)) Api::error("Artist not found", 404);
Api::json(AlbumController::getArtistAlbums($artistID, ...Api::listOptions(AlbumController::class, "releasedate", "DESC")));
