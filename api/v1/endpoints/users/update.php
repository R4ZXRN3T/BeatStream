<?php
Api::parseMultipartBody();
Api::requireAdmin();

$user = UserController::getUserByID(Api::param()) ?? Api::error("User not found", 404);

// Every field is optional, omitted fields keep their current value. Access and admin flags have their own endpoints.
$username = Api::has('username') ? Api::string('username', true) : $user->getUsername();
$email = Api::has('email') ? Api::string('email', true) : $user->getEmail();
$newPassword = Api::input('newPassword');
if ($newPassword !== null && (!is_string($newPassword) || $newPassword === '')) $newPassword = null;
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::error("Invalid email address");

[$imageID, $uploaded] = Api::updatedImageID($user->getImageID());
$recommendationsEnabled = Api::bool('recommendationsEnabled');
$historyPaused = Api::bool('historyPaused');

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
	if (!$saved && $uploaded) ImageController::deleteIfUnused($imageID);
}

Api::json(UserController::getUserByID($user->getUserID())->toArray(true));
