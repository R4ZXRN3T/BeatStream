<?php
if (!registrationEnabled()) Api::error("Registration is disabled. Ask an admin to create an account for you.", 403);

$username = Api::string('username', true);
$email = Api::string('email', true);
$password = Api::input('password');
$imageFile = Api::file('image');

if (!is_string($password) || $password === '') Api::error("Missing required parameter: password");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::error("Invalid email address");
if (UserController::usernameExists($username)) Api::error("Username already exists.", 409);
if (UserController::emailExists($email)) Api::error("Email already exists.", 409);

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : null;

// Clean up uploaded files if saving fails
$saved = false;
try {
	// New accounts have to be granted access by an admin
	$userID = UserController::insertUser(new User(0, $username, $email, $password, false, false, false, $imageID));
	$saved = true;
} finally {
	if (!$saved) ImageController::deleteIfUnused($imageID);
}

Api::success("User created successfully.", 201, ["userID" => $userID]);
