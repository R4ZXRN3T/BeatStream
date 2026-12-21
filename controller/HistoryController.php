<?php

includeController(ControllerType::DATABASE);
includeController(ControllerType::SONG_CONTROLLER);

/**
 * A user's listening history: their plays (the plays table) and skips (the skips table, see
 * PlayController::recordSkip()), plus the songs and artists they are not interested in. All of it is what the
 * recommendations learn from (RecommendationController), so every change here makes the user's taste be computed
 * again.
 *
 * Deleting history really deletes the plays, so the song and album play counts go down too. Plays that are still
 * waiting to be scrobbled are not submitted anymore, already submitted ones stay on ListenBrainz/Last.fm.
 */
class HistoryController
{
	/**
	 * The user's plays, newest first.
	 * @return array{total: int, items: list<array{playID: int, playedDate: string, albumID: ?string, song: Song}>}
	 */
	public static function getPlays(string $userID, int $limit, int $offset): array
	{
		$total = (int)Database::fetchOne("SELECT COUNT(*) AS n FROM plays WHERE userID = ?", [$userID])["n"];
		$rows = Database::fetchAll(
			"SELECT playID, songID, albumID, playedDate FROM plays WHERE userID = ? ORDER BY playedDate DESC, playID DESC LIMIT ? OFFSET ?",
			[$userID, max(0, $limit), max(0, $offset)]
		);
		$songs = [];
		foreach (SongController::hydrate(array_column($rows, "songID")) as $song) $songs[$song->getSongID()] = $song;

		$items = [];
		foreach ($rows as $row) {
			$song = $songs[(string)$row["songID"]] ?? null;
			if ($song === null) continue;
			$items[] = [
				"playID" => (int)$row["playID"],
				"playedDate" => $row["playedDate"],
				"albumID" => $row["albumID"] === null ? null : (string)$row["albumID"],
				"song" => $song,
			];
		}
		return ["total" => $total, "items" => $items];
	}

	/**
	 * Deletes the given plays of the user (playIDs of other users are ignored).
	 * @param int[] $playIDs
	 * @return int number of deleted plays
	 */
	public static function deletePlays(string $userID, array $playIDs): int
	{
		$playIDs = array_values(array_unique(array_map(intval(...), $playIDs)));
		if ($playIDs === []) return 0;
		$placeholders = Database::placeholders(count($playIDs));

		return Database::transaction(function () use ($userID, $playIDs, $placeholders) {
			Database::execute("DELETE FROM scrobble_queue WHERE playID IN (SELECT playID FROM plays WHERE userID = ? AND playID IN ($placeholders))",
				[$userID, ...$playIDs]);
			$deleted = Database::execute("DELETE FROM plays WHERE userID = ? AND playID IN ($placeholders)", [$userID, ...$playIDs]);
			self::tasteChanged($userID);
			return $deleted;
		});
	}

	/**
	 * Deletes the user's plays and skips between $from and $to (inclusive, 'YYYY-MM-DD HH:MM:SS'), both null deletes
	 * the whole history.
	 * @return array{plays: int, skips: int} how many were deleted
	 */
	public static function deleteRange(string $userID, ?string $from, ?string $to): array
	{
		$where = fn(string $column) => "userID = ?" . ($from !== null ? " AND $column >= ?" : "") . ($to !== null ? " AND $column <= ?" : "");
		$plays = $where("playedDate");
		$skips = $where("skippedAt");
		$params = [$userID, ...array_filter([$from, $to], fn($value) => $value !== null)];

		return Database::transaction(function () use ($userID, $plays, $skips, $params) {
			Database::execute("DELETE FROM scrobble_queue WHERE playID IN (SELECT playID FROM plays WHERE $plays)", $params);
			$result = [
				"plays" => Database::execute("DELETE FROM plays WHERE $plays", $params),
				"skips" => Database::execute("DELETE FROM skips WHERE $skips", $params),
			];
			self::tasteChanged($userID);
			return $result;
		});
	}

	/** Deletes every skip of the user. @return int how many were deleted */
	public static function deleteSkips(string $userID): int
	{
		$deleted = Database::execute("DELETE FROM skips WHERE userID = ?", [$userID]);
		self::tasteChanged($userID);
		return $deleted;
	}

	/** @return array{plays: int, skips: int, notInterested: int, oldestPlay: ?string} */
	public static function summary(string $userID): array
	{
		$row = Database::fetchOne("
			SELECT
				(SELECT COUNT(*) FROM plays WHERE userID = ?) AS plays,
				(SELECT COUNT(*) FROM skips WHERE userID = ?) AS skips,
				(SELECT COUNT(*) FROM not_interested WHERE userID = ?) AS notInterested,
				(SELECT MIN(playedDate) FROM plays WHERE userID = ?) AS oldestPlay",
			[$userID, $userID, $userID, $userID]);
		return [
			"plays" => (int)$row["plays"],
			"skips" => (int)$row["skips"],
			"notInterested" => (int)$row["notInterested"],
			"oldestPlay" => $row["oldestPlay"],
		];
	}

	// ---------------------------------------------------------------------------------------------------------- not interested

	/**
	 * The songs and artists the user doesn't want to be recommended, newest first.
	 * @return list<array{type: string, addedAt: string, song?: Song, artist?: Artist}>
	 */
	public static function getNotInterested(string $userID): array
	{
		includeController(ControllerType::ARTIST_CONTROLLER);
		$rows = Database::fetchAll("SELECT songID, artistID, addedAt FROM not_interested WHERE userID = ? ORDER BY addedAt DESC", [$userID]);

		$songs = [];
		foreach (SongController::hydrate(array_filter(array_column($rows, "songID"))) as $song) $songs[$song->getSongID()] = $song;
		$artists = [];
		foreach (ArtistController::hydrate(array_filter(array_column($rows, "artistID"))) as $artist) $artists[$artist->getArtistID()] = $artist;

		$items = [];
		foreach ($rows as $row) {
			if ($row["songID"] !== null && isset($songs[(string)$row["songID"]])) {
				$items[] = ["type" => "song", "addedAt" => $row["addedAt"], "song" => $songs[(string)$row["songID"]]];
			} elseif ($row["artistID"] !== null && isset($artists[(string)$row["artistID"]])) {
				$items[] = ["type" => "artist", "addedAt" => $row["addedAt"], "artist" => $artists[(string)$row["artistID"]]];
			}
		}
		return $items;
	}

	/**
	 * Marks a song or an artist (exactly one of both) as "not interested", or removes the mark.
	 * @throws InvalidArgumentException if the song/artist doesn't exist
	 */
	public static function setNotInterested(string $userID, ?string $songID, ?string $artistID, bool $notInterested): void
	{
		if (($songID === null) === ($artistID === null)) throw new InvalidArgumentException("Give either a songID or an artistID");
		$column = $songID !== null ? "songID" : "artistID";
		$id = $songID ?? $artistID;
		$table = $songID !== null ? "song" : "artist";

		if ($notInterested) {
			if (Database::fetchOne("SELECT 1 FROM $table WHERE $column = ?", [$id]) === null) {
				throw new InvalidArgumentException(ucfirst($table) . " not found");
			}
			Database::execute("INSERT INTO not_interested (userID, $column, addedAt) VALUES (?, ?, ?) ON CONFLICT DO NOTHING",
				[$userID, $id, date('Y-m-d H:i:s')]);
		} else {
			Database::execute("DELETE FROM not_interested WHERE userID = ? AND $column = ?", [$userID, $id]);
		}
		self::tasteChanged($userID);
	}

	/** The user's taste is computed again on the next recommendation (see RecommendationController::taste()). */
	public static function tasteChanged(string $userID): void
	{
		Database::execute("UPDATE users SET tasteUpdatedAt = NULL WHERE userID = ?", [$userID]);
	}
}
