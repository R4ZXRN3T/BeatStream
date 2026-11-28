<?php
Api::requireAdmin();
$value = Api::bool('admin') ?? Api::error("Missing required parameter: admin");
if (Api::param() == Api::currentUser()["userID"]) Api::error("Changing your own admin status is not allowed.", 403);
if (!UserController::setAdmin(Api::param(), $value)) Api::error("User not found", 404);
Api::success("Admin updated successfully", 200, ["admin" => $value]);
