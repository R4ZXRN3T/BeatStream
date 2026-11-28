<?php
require __DIR__ . '/_owner.php';
/** @var Playlist $playlist set by _owner.php */
PlaylistController::deletePlaylist($playlist->getPlaylistID());
Api::success("Playlist deleted successfully");
