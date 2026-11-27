<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/TextController.php";

/**
 * Song lyrics, plain text or LRC (timestamps like "[01:23.45]" are kept as imported).
 */
class LyricsController extends TextController
{
	protected const TABLE = "lyrics";
	protected const ID = "lyricsID";

	/** True if the lyrics contain at least one LRC line timestamp. */
	public static function isSynced(string $lyrics): bool
	{
		return preg_match('/^\s*\[\d{1,3}:\d{2}(?:[.:]\d{1,3})?]/m', $lyrics) === 1;
	}
}
