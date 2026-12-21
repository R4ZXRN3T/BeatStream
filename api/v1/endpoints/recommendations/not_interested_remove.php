<?php
/** Recommend this songID or artistID again. Admins: userID of another user. */
require __DIR__ . '/_user.php';
/** @var string $userID */
HistoryController::setNotInterested($userID, Api::id('songID'), Api::id('artistID'), false);
Api::success("Removed from \"Not interested\"");
