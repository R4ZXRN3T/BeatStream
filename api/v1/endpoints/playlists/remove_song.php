<?php
require __DIR__ . '/_owner.php';
if (!PlaylistController::removeSong($playlist->getPlaylistID(), Api::param('songID'))) Api::error("Song is not in the playlist", 404);
Api::success("Song removed from playlist");
