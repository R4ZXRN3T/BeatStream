<?php
$auth = Api::requireLogin();
Api::json($auth["user"]->toArray(true) + [
		"artistID" => UserController::getUserArtistID($auth["userID"]),
		"viaApiKey" => $auth["viaApiKey"],
	]);
