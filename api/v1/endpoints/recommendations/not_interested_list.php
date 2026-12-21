<?php
/** Songs and artists the user doesn't want to be recommended. Admins: userID of another user. */
require __DIR__ . '/_user.php';
/** @var string $userID */
Api::json(HistoryController::getNotInterested($userID));
