<?php
Api::requireAccess();
$artistID = Api::param();
if (!ArtistController::idExists($artistID)) Api::error("Artist not found", 404);
Api::json(SongController::getArtistSongs($artistID, ...Api::listOptions(SongController::class)));
