<?php
/**
 * The songs of a mix of the home page (key*, e.g. "supermix"), see RecommendationController::mix(). 404 if the user
 * turned the recommendations off, like for a mix that doesn't exist (mixes.php then lists none).
 */
$auth = Api::requireAccess();
$key = Api::string('key', true);
if (!RecommendationController::enabledFor($auth["userID"])) Api::error("Recommendations are turned off", 404);
Api::json(RecommendationController::mix($auth["userID"], $key)
	?? Api::error("This mix doesn't exist anymore, reload the page", 404));
