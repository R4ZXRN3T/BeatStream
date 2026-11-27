<?php
$auth = Api::requireAccess();
$user = UserController::getUserByID(Api::param()) ?? Api::error("User not found", 404);
Api::json($user->toArray($auth["isAdmin"] || $user->getUserID() === $auth["userID"]));
