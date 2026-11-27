<?php
// PHP only parses multipart bodies of POST requests itself, PATCH uploads need request_parse_body()
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && Api::$body === null && str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
	try {
		[$_POST, $_FILES] = request_parse_body();
	} catch (RequestParseBodyException $e) {
		Api::error("Invalid multipart body: " . $e->getMessage());
	}
}

$auth = Api::requireAccess();
$user = $auth["user"];

// Every field is optional, omitted fields keep their current value
$username = Api::string('username') ?? $user->getUsername();
$email = Api::string('email') ?? $user->getEmail();
$newPassword = Api::input('newPassword');
$currentPassword = Api::input('currentPassword');
$imageFile = Api::file('image');
$removeImage = Api::bool('removeImage', false);

if ($newPassword !== null && (!is_string($newPassword) || $newPassword === '')) $newPassword = null;
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::error("Invalid email address");

// Changing the email or password requires the current password
$emailChanged = strcasecmp($email, $user->getEmail()) !== 0;
if ($emailChanged || $newPassword !== null) {
	if (!is_string($currentPassword) || $currentPassword === '') Api::error("The current password is required to change the email or password");
	if (!UserController::verifyPassword($user, $currentPassword)) Api::error("Current password is incorrect", 403);
}

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : ($removeImage ? null : $user->getImageID());

try {
	UserController::updateUser($user->getUserID(), $username, $email, $imageID, $newPassword);
} catch (Throwable $e) {
	if ($imageFile !== null && $imageID !== $user->getImageID()) ImageController::deleteIfUnused($imageID);
	if ($e instanceof InvalidArgumentException && str_contains($e->getMessage(), "already exists")) Api::error($e->getMessage(), 409);
	throw $e;
}

$updated = UserController::getUserByID($user->getUserID());
Api::json([
	"success" => true,
	"message" => "Account updated successfully",
	"user" => $updated->toArray(true),
]);
