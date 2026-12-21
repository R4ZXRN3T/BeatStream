<?php
/** Never recommend this songID or the songs of this artistID (exactly one of both). Admins: userID of another user. */
require __DIR__ . '/_user.php';
/** @var string $userID */
HistoryController::setNotInterested($userID, Api::id('songID'), Api::id('artistID'), true);
Api::success("You won't get this recommended anymore", 201);
