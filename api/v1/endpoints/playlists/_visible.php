<?php
/**
 * Loads the playlist from the {id} route parameter (LM = the caller's Liked Music) and makes sure the caller may see it.
 * Private playlists of other users are reported as not found. Sets $auth and $playlist.
 */
$auth = Api::requireAccess();
$playlist = PlaylistController::getPlaylistByID(PlaylistController::resolveID(Api::param(), $auth["userID"])) ?? Api::error("Playlist not found", 404);
if (!PlaylistController::isVisibleTo($playlist, $auth["userID"], $auth["isAdmin"])) Api::error("Playlist not found", 404);
