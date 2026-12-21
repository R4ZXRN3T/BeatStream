<?php
/** How far the analyzer is (docker/analyzer), see RecommendationController::status(). */
Api::requireAccess();
Api::json(RecommendationController::status());
