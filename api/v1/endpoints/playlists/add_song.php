<?php
require __DIR__ . '/_owner.php';
$songID = Api::int('songID', true);
if (!SongController::idExists($songID)) Api::error("Song not found", 404);
if (!PlaylistController::addSong($playlist->getPlaylistID(), $songID)) Api::error("Song is already in the playlist", 409);
Api::success("Song added to playlist", 201);
