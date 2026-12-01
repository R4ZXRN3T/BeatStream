<?php
require __DIR__ . '/_owner.php';
/** @var Playlist $playlist set by _owner.php */
if ($playlist->isLikes()) Api::error(PlaylistController::LIKES_NAME . " can't be deleted", 403);
PlaylistController::deletePlaylist($playlist->getPlaylistID());
Api::success("Playlist deleted successfully");
