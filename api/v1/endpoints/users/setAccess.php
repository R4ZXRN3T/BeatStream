<?php
Api::requireAdmin();
$value = Api::bool('access') ?? Api::error("Missing required parameter: access");
if (!UserController::setAccess(Api::param(), $value)) Api::error("User not found", 404);
Api::success("Access updated successfully", 200, ["access" => $value]);
