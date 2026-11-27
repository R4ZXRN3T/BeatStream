<?php
Api::requireAccess();
$songID = Api::param();
if (!SongController::idExists($songID)) Api::error("Song not found", 404);
Api::json(AlbumController::getSongAlbum($songID) ?? Api::error("Song is not on any album", 404));
