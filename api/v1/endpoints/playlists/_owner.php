<?php
/**
 * Loads the playlist from the {id} route parameter (LM = the caller's Liked Music) and makes sure the caller created it
 * or is an admin. Sets $auth and $playlist.
 */
require __DIR__ . '/_visible.php';
/** @var array $auth */
/** @var Playlist $playlist */
if ($playlist->getCreatorID() !== $auth["userID"] && !$auth["isAdmin"]) Api::error("You can only modify your own playlists", 403);
