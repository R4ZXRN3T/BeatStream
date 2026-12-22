<?php
/**
 * Songs that continue from songIDs* (oldest first, the last one counts most), without the songs in exclude
 * (e.g. the queue). limit: 1..50, default 20. Used for autoplay and "Start radio", see RecommendationController::radio().
 * Empty if the user turned the recommendations off.
 */
$auth = Api::requireAccess();
$seedIDs = array_slice(Api::idList('songIDs', true), -10);
$excludeIDs = array_slice(Api::idList('exclude'), -500);
$limit = min(50, max(1, Api::int('limit') ?? 20));
if (!RecommendationController::enabledFor($auth["userID"])) Api::json([]);
Api::json(RecommendationController::radio($auth["userID"], $seedIDs, $excludeIDs, $limit));
