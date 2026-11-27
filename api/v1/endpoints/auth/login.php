<?php
$email = Api::string('email', true);
$password = Api::input('password');
if (!is_string($password) || $password === '') Api::error("Missing required parameter: password");

$user = UserController::getUserByEmail($email);
if ($user === null || !UserController::verifyPassword($user, $password)) Api::error("Invalid email or password.", 401);

if (session_status() === PHP_SESSION_NONE) session_start();
session_regenerate_id(true);
$_SESSION['account_loggedin'] = true;
$_SESSION['email'] = $user->getEmail();
$_SESSION['username'] = $user->getUsername();
$_SESSION['userID'] = $user->getUserID();
$_SESSION['hasAccess'] = $user->hasAccess();
$_SESSION['isAdmin'] = $user->isAdmin();
$_SESSION['imageID'] = $user->getImageID();

Api::json(["success" => true, "user" => $user->toArray(true)]);
