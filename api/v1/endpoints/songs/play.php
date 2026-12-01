<?php
/**
 * Completes a listen started with POST /songs/{id}/listen (listenID*) and records the play, see PlayController.
 * Submits it to the caller's scrobbling services after the response.
 */
$auth = Api::requireAccess();
$songID = Api::param();
$listenID = Api::id('listenID', true);
if (!SongController::idExists($songID)) Api::error("Song not found", 404);

$playID = PlayController::completeListen($listenID, $songID, $auth["userID"])
	?? Api::error("Unknown listen: it was already counted, replaced by a newer one or never started for this song", 409);

$userID = $auth["userID"];
IntegrationController::afterResponse(fn() => IntegrationController::processQueue($userID));
Api::success("Play recorded");
