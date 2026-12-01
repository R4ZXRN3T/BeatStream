<?php
/** Public playlists and the caller's own. includePrivate=true (admins only) searches every playlist. */
$auth = Api::requireAccess();
$includePrivate = Api::bool('includePrivate', false);
if ($includePrivate && !$auth["isAdmin"]) Api::error("Only admins can search private playlists", 403);
Api::json(PlaylistController::searchVisible(Api::string('query') ?? '', $auth["userID"], $includePrivate, ...Api::listOptions(PlaylistController::class)));
