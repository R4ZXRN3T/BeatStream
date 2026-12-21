<?php
/** The mixes of the home page, see RecommendationController::mixes(). Empty if the user turned the recommendations off. */
$auth = Api::requireAccess();
if (!RecommendationController::enabledFor($auth["userID"])) Api::json([]);
Api::json(RecommendationController::mixes($auth["userID"]));
