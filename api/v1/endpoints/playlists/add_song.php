<?php
require __DIR__ . '/_owner.php';
/** @var Playlist $playlist set by _owner.php */
$songID = Api::id('songID', true);
if (!SongController::idExists($songID)) Api::error("Song not found", 404);
if (!PlaylistController::addSong($playlist->getPlaylistID(), $songID)) Api::error("Song is already in the playlist", 409);
Api::success("Song added to playlist", 201);
