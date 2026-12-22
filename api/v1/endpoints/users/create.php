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
if (UserController::usernameExists($username)) Api::error("Username already exists.", 409);
if (UserController::emailExists($email)) Api::error("Email already exists.", 409);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : null;

// Clean up uploaded files if saving fails
$saved = false;
try {
	// isArtist is set automatically when an artist profile is linked to the user
	$userID = UserController::insertUser(new User(0, $username, $email, $password, $hasAccess, $isAdmin, false, $imageID));
	$saved = true;
} finally {
	if (!$saved) ImageController::deleteIfUnused($imageID);
}

Api::success("User created successfully", 201, ["userID" => $userID, "imageID" => $imageID]);
