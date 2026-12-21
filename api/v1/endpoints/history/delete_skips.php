<?php
/** Forgets every skipped song of the user (they are a weak "not now" for the recommendations). Admins: userID. */
require dirname(__DIR__) . '/recommendations/_user.php';
/** @var string $userID */
$deleted = HistoryController::deleteSkips($userID);
Api::success("Forgot $deleted skip(s)", 200, ["skips" => $deleted]);
