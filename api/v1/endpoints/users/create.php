<?php
Api::requireAdmin();

$username = Api::string('username', true);
$email = Api::string('email', true);
$password = Api::input('password') ?? Api::error("Missing required parameter: password");
$hasAccess = Api::bool('hasAccess', false);
$isAdmin = Api::bool('isAdmin', false);
$imageFile = Api::file('image');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::error("Invalid email address");
if (!is_string($password) || $password === '') Api::error("Missing required parameter: password");

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : null;

try {
	// isArtist is set automatically when an artist profile is linked to the user
	$userID = UserController::insertUser(new User(0, $username, $email, $password, $hasAccess, $isAdmin, false, $imageID));
} catch (Throwable $e) {
	ImageController::deleteIfUnused($imageID);
	throw $e;
}

Api::success("User created successfully", 201, ["userID" => $userID, "imageID" => $imageID]);
