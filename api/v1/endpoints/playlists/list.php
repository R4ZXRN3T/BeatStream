<?php
/** Public playlists and the caller's own. includePrivate=true (admins only) lists every playlist. */
$auth = Api::requireAccess();
$includePrivate = Api::bool('includePrivate', false);
if ($includePrivate && !$auth["isAdmin"]) Api::error("Only admins can list private playlists", 403);
Api::json(PlaylistController::getVisibleList($auth["userID"], $includePrivate, ...Api::listOptions(PlaylistController::class)));
