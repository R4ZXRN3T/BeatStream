<?php
Api::parseMultipartBody();

$auth = Api::requireAccess();
$user = $auth["user"];

// Every field is optional, omitted fields keep their current value
$username = Api::string('username') ?? $user->getUsername();
$email = Api::string('email') ?? $user->getEmail();
$newPassword = Api::input('newPassword');
$currentPassword = Api::input('currentPassword');
$imageFile = Api::file('image');
$removeImage = Api::bool('removeImage', false);
// Recommendation settings (Settings -> Recommendations), they don't need the password
$recommendationsEnabled = Api::bool('recommendationsEnabled');
$historyPaused = Api::bool('historyPaused');

if ($newPassword !== null && (!is_string($newPassword) || $newPassword === '')) $newPassword = null;
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::error("Invalid email address");

// Changing the email or password requires the current password
$emailChanged = strcasecmp($email, $user->getEmail()) !== 0;
if ($emailChanged || $newPassword !== null) {
	if (!is_string($currentPassword) || $currentPassword === '') Api::error("The current password is required to change the email or password");
	if (!UserController::verifyPassword($user, $currentPassword)) Api::error("Current password is incorrect", 403);
}

$imageID = $imageFile !== null ? ImageController::insertImage($imageFile) : ($removeImage ? null : $user->getImageID());

// Clean up uploaded files if saving fails
$saved = false;
try {
	Database::transaction(function () use ($user, $username, $email, $imageID, $newPassword, $recommendationsEnabled, $historyPaused) {
		UserController::updateUser($user->getUserID(), $username, $email, $imageID, $newPassword);
		UserController::updateRecommendationSettings($user->getUserID(), $recommendationsEnabled, $historyPaused);
	});
	$saved = true;
} catch (InvalidArgumentException $e) {
	if (str_contains($e->getMessage(), "already exists")) Api::error($e->getMessage(), 409);
	throw $e;
} finally {
	if (!$saved && $imageFile !== null && $imageID !== $user->getImageID()) ImageController::deleteIfUnused($imageID);
}

$updated = UserController::getUserByID($user->getUserID());
Api::json([
	"success" => true,
	"message" => "Account updated successfully",
	"user" => $updated->toArray(true),
]);
