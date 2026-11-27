<?php
Api::requireAccess();
$userID = Api::param();
if (!UserController::idExists($userID)) Api::error("User not found", 404);
Api::json(PlaylistController::getUserPlaylists($userID, ...Api::listOptions(PlaylistController::class)));
