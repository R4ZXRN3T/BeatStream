<?php
/** Never recommend this songID or the songs of this artistID (exactly one of both). Admins: userID of another user. */
require __DIR__ . '/_user.php';
/** @var string $userID */
try {
	HistoryController::setNotInterested($userID, Api::id('songID'), Api::id('artistID'), true);
} catch (InvalidArgumentException $e) {
	if (str_ends_with($e->getMessage(), "not found")) Api::error($e->getMessage(), 404);
	throw $e;
}
Api::success("You won't get this recommended anymore", 201);
