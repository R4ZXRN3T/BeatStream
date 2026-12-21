<?php
/** The songs of a mix of the home page (key*, e.g. "supermix" or "style-3"), see RecommendationController::mix(). */
$auth = Api::requireAccess();
$key = Api::string('key', true);
Api::json(RecommendationController::mix($auth["userID"], $key)
	?? Api::error("This mix doesn't exist anymore, reload the page", 404));
