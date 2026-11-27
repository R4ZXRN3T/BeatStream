<?php
Api::requireAccess();
$playlistID = Api::param();
if (!PlaylistController::idExists($playlistID)) Api::error("Playlist not found", 404);
Api::json(SongController::getPlaylistSongs($playlistID));
