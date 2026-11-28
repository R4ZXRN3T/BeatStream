<?php
Api::requireAdmin();
$value = Api::bool('access') ?? Api::error("Missing required parameter: access");
if (Api::param() == Api::currentUser()["userID"]) Api::error("Changing your own access is not allowed.", 403);
if (!UserController::setAccess(Api::param(), $value)) Api::error("User not found", 404);
Api::success("Access updated successfully", 200, ["access" => $value]);
