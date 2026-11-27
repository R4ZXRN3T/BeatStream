<?php
Api::requireAdmin();
$id = Api::param();
if (!UserController::idExists($id)) Api::error("User not found", 404);
UserController::deleteUser($id);
Api::success("User deleted successfully");
