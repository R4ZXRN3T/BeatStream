<?php
$auth = Api::requireAccess();

// "key" instead of "api_key", which is used to authenticate the request itself
$apiKey = Api::string('key', true);

if (!ApiController::apiKeyBelongsToUser($apiKey, $auth["userID"]) && !$auth["isAdmin"]) Api::error("API key not found", 404);
if (!ApiController::deleteApiKey($apiKey)) Api::error("API key not found", 404);

Api::success("API key deleted successfully");
