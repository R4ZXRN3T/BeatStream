<?php
/** token*: from Last.fm's redirect, state*: the lastfmState parameter of the callback (see lastfm_authorize.php). */
$auth = Api::requireAccess();
$token = Api::string('token', true);
$state = Api::string('state', true);

// The state can only be used once and for 15 minutes
if (session_status() === PHP_SESSION_NONE) session_start();
$expected = $_SESSION['lastfmState'] ?? null;
unset($_SESSION['lastfmState']);
session_write_close();
if (!is_array($expected) || time() - (int)$expected['createdAt'] > 900 || !hash_equals((string)$expected['value'], $state)) {
	Api::error("The Last.fm authorization has expired or was not started here, please try again", 403);
}

try {
	IntegrationController::connectLastFm($auth["userID"], $token);
} catch (ScrobbleException $e) {
	Api::error($e->getMessage(), $e->permanent ? 400 : 502);
}
Api::json(["success" => true, "message" => "Last.fm connected"] + IntegrationController::describe($auth["userID"]));
