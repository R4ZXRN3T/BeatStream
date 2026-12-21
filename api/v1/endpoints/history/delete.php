<?php
/**
 * Deletes plays from the user's history. One of:
 *   playIDs: the given plays
 *   from / to: everything (plays and skips) between these times ('YYYY-MM-DD' or 'YYYY-MM-DD HH:MM:SS', inclusive)
 *   all=true: the whole history (plays and skips)
 * Admins: userID of another user. The plays are deleted for good, so play counts go down. See HistoryController.
 */
require dirname(__DIR__) . '/recommendations/_user.php';
/** @var string $userID */

$playIDs = Api::input('playIDs');
if ($playIDs !== null) {
	if (is_string($playIDs)) $playIDs = $playIDs === '' ? [] : explode(',', $playIDs);
	if (!is_array($playIDs)) Api::error("playIDs must be a list");
	foreach ($playIDs as $playID) {
		if (filter_var($playID, FILTER_VALIDATE_INT) === false) Api::error("playIDs must be a list of integers");
	}
	$deleted = HistoryController::deletePlays($userID, $playIDs);
	Api::success("Deleted $deleted play(s)", 200, ["plays" => $deleted]);
}

$time = function (string $key, bool $end): ?string {
	$value = Api::string($key);
	if ($value === null) return null;
	if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) $value .= $end ? ' 23:59:59' : ' 00:00:00';
	$parsed = DateTime::createFromFormat('!Y-m-d H:i:s', $value);
	if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $value) Api::error("Parameter '$key' must be a date (YYYY-MM-DD) or a time (YYYY-MM-DD HH:MM:SS)");
	return $value;
};
$from = $time('from', false);
$to = $time('to', true);
if ($from === null && $to === null && !Api::bool('all', false)) Api::error("Send playIDs, from/to or all=true");
if ($from !== null && $to !== null && $from > $to) Api::error("from must be before to");

$deleted = HistoryController::deleteRange($userID, $from, $to);
Api::success("Deleted {$deleted['plays']} play(s) and {$deleted['skips']} skip(s)", 200, $deleted);
