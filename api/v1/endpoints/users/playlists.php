<?php
/** Other users (except admins) only get the public playlists. */
$auth = Api::requireAccess();
$userID = Api::param();
if (!UserController::idExists($userID)) Api::error("User not found", 404);
Api::json(PlaylistController::getUserPlaylists($userID, $auth["userID"], $auth["isAdmin"], ...Api::listOptions(PlaylistController::class)));
