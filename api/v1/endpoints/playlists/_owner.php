<?php
/**
 * Loads the playlist from the {id} route parameter and makes sure the caller created it or is an admin.
 * Sets $auth and $playlist.
 */
$auth = Api::requireAccess();
$playlist = PlaylistController::getPlaylistByID(Api::param()) ?? Api::error("Playlist not found", 404);
if ($playlist->getCreatorID() !== $auth["userID"] && !$auth["isAdmin"]) Api::error("You can only modify your own playlists", 403);
