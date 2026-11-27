<?php
$auth = Api::requireAccess();
$options = Api::listOptions(UserController::class);
if ($options["sortBy"] !== null && strtolower($options["sortBy"]) === "email" && !$auth["isAdmin"]) Api::error("Only admins can sort by email", 403);

$users = UserController::searchUsers(Api::string('query') ?? '', $auth["isAdmin"], ...$options);
Api::json(array_map(fn(User $u) => $u->toArray($auth["isAdmin"] || $u->getUserID() === $auth["userID"]), $users));
