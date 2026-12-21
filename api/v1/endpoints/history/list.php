<?php
/**
 * The user's plays, newest first: {total, items: [{playID, playedDate, albumID, song}]}. limit (default 50, at most
 * 200) and offset. Admins: userID of another user. With summary=true also the number of plays, skips and
 * "not interested" entries.
 */
require dirname(__DIR__) . '/recommendations/_user.php';
/** @var string $userID */
$limit = min(200, max(1, Api::int('limit') ?? 50));
$offset = max(0, Api::int('offset') ?? 0);
$result = HistoryController::getPlays($userID, $limit, $offset);
if (Api::bool('summary', false)) $result["summary"] = HistoryController::summary($userID);
Api::json($result);
