<?php
/**
 * Starts a listen when playback begins, see PlayController. Optional albumID: the album the song is played from.
 * Sends "now playing" to the caller's scrobbling services after the response.
 */
$auth = Api::requireAccess();
$songID = Api::param();
$listen = PlayController::startListen($songID, $auth["userID"], Api::id('albumID')) ?? Api::error("Song not found", 404);

$userID = $auth["userID"];
IntegrationController::afterResponse(fn() => IntegrationController::sendNowPlaying($userID, $songID, $listen["albumID"]));
Api::success("Listen started", 201, ["listenID" => $listen["listenID"], "requiredSeconds" => $listen["requiredSeconds"]]);
