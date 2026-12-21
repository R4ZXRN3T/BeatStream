<?php
/**
 * The user whose history / "not interested" list is managed: the caller, or for admins the user given as userID.
 * Sets $auth and $userID.
 */
$auth = Api::requireAccess();
$userID = Api::id('userID') ?? $auth["userID"];
if ($userID !== $auth["userID"]) {
	if (!$auth["isAdmin"]) Api::error("Only admins can manage the history of other users", 403);
	if (!UserController::idExists($userID)) Api::error("User not found", 404);
}
