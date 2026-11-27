<?php
Api::requireAdmin();
$value = Api::bool('admin') ?? Api::error("Missing required parameter: admin");
if (!UserController::setAdmin(Api::param(), $value)) Api::error("User not found", 404);
Api::success("Admin updated successfully", 200, ["admin" => $value]);
