<?php
/** token*: the ListenBrainz user token, apiUrl: the server's API root (default https://api.listenbrainz.org). */
$auth = Api::requireAccess();
$token = Api::string('token', true);

try {
	IntegrationController::connectListenBrainz($auth["userID"], Api::string('apiUrl'), $token);
} catch (ScrobbleException $e) {
	Api::error($e->getMessage(), $e->permanent ? 400 : 502);
}
Api::json(["success" => true, "message" => "ListenBrainz connected"] + IntegrationController::describe($auth["userID"]));
