<?php
/**
 * The songs of the home page, see RecommendationController::quickPicks(). limit: 1..50, default 20. With the
 * recommendations off, random songs.
 */
$auth = Api::requireAccess();
$limit = min(50, max(1, Api::int('limit') ?? 20));
if (!RecommendationController::enabledFor($auth["userID"])) Api::json(SongController::getRandom($limit));
Api::json(RecommendationController::quickPicks($auth["userID"], $limit));
