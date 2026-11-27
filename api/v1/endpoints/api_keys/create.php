<?php
$auth = Api::requireAccess();

$canExpire = Api::bool('canExpire', true);
$adminAccess = Api::bool('adminAccess', false);
$expiresAtInput = Api::string('expiresAt');

if ($adminAccess && !$auth["isAdmin"]) Api::error("Only admins can create API keys with admin access", 403);

$expiresAt = null;
if ($expiresAtInput !== null) {
	try {
		$expiresAt = new DateTime($expiresAtInput);
	} catch (Exception) {
		Api::error("Invalid expiresAt parameter");
	}
	if ($expiresAt <= new DateTime()) Api::error("expiresAt must be in the future");
}

$apiKey = ApiController::createApiKey($auth["userID"], $canExpire, $expiresAt, $adminAccess);
Api::success("API key created successfully", 201, ["apiKey" => $apiKey]);
