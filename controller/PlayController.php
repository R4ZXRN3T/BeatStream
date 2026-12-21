<?php

includeController(ControllerType::DATABASE);

/**
 * The plays table: one row per listen, with the album the song was played from.
 * Song and album play counts are counted from it.
 *
 * Plays are recorded in two steps, so they can't be forged by simply calling an endpoint: the player starts a listen
 * when playback begins (startListen(), POST /songs/{id}/listen) and completes it once the song was listened to long
 * enough (completeListen(), POST /songs/{id}/play). The server checks that enough time has passed in between.
 * The required time follows the ListenBrainz/Last.fm rule (requiredListenSeconds()), so every play is also a scrobble.
 */
class PlayController
{
	/** Play count of the song in the current row, for SongController::SORT_COLUMNS. */
	public const string SONG_PLAYCOUNT_SQL = "(SELECT COUNT(*) FROM plays WHERE plays.songID = song.songID)";
	/** Play count of the album in the current row, for AlbumController::SORT_COLUMNS. */
	public const string ALBUM_PLAYCOUNT_SQL = "(SELECT COUNT(*) FROM plays WHERE plays.albumID = album.albumID)";

	/** A song counts as played after half of its length, but at most after this many seconds. Same in components/player.js. */
	public const int LISTEN_MAX_SECONDS = 240;
	public const float LISTEN_RATIO = 0.5;
	/** Allowed difference between the player's and the server's measurement (request latency, rounding to seconds). */
	private const int LISTEN_TOLERANCE_SECONDS = 3;
	/** Open listens are deleted by cleanupJob.php after this long. */
	public const int LISTEN_EXPIRY_SECONDS = 2 * 86400;

	/**
	 * Starts a listen of the song, replacing the user's previous open listen (a user can only listen to one song at a
	 * time). $albumID is resolved like in recordPlay().
	 * @return array{listenID: string, albumID: ?string, requiredSeconds: int}|null null if the song does not exist
	 */
	public static function startListen(string $songID, string $userID, ?string $albumID = null): ?array
	{
		return Database::transaction(function () use ($songID, $userID, $albumID) {
			$song = Database::fetchOne("SELECT songLength FROM song WHERE songID = ?", [$songID]);
			if ($song === null) return null;
			$albumID = self::resolveAlbumID($songID, $albumID);

			self::recordSkip($userID, $songID);
			Database::execute("DELETE FROM listen WHERE userID = ?", [$userID]);
			$listenID = Database::generateID("listen", "listenID");
			Database::execute("INSERT INTO listen (listenID, userID, songID, albumID, startedAt) VALUES (?, ?, ?, ?, ?)",
				[$listenID, $userID, $songID, $albumID, date('Y-m-d H:i:s')]);

			return ["listenID" => $listenID, "albumID" => $albumID, "requiredSeconds" => self::requiredListenSeconds((int)$song["songLength"])];
		});
	}

	/** $albumID if it contains the song, else the song's earliest album (null if the song is on no album). */
	private static function resolveAlbumID(string $songID, ?string $albumID): ?string
	{
		if ($albumID !== null && Database::fetchOne("SELECT 1 FROM in_album WHERE songID = ? AND albumID = ? LIMIT 1", [$songID, $albumID]) !== null) {
			return $albumID;
		}
		includeController(ControllerType::ALBUM_CONTROLLER);
		return AlbumController::getSongAlbumID($songID);
	}

	/**
	 * A listen that is replaced by one of another song before it counted as a play was skipped (a weak "not now" for
	 * the recommendations). Listens that were open for longer than needed for a play are not counted: the song was
	 * probably paused, not skipped. Nothing is recorded while the user's history is paused.
	 */
	private static function recordSkip(string $userID, string $nextSongID): void
	{
		$previous = Database::fetchOne("
			SELECT listen.songID, listen.startedAt, song.songLength, users.historyPaused
			FROM listen
			JOIN song ON song.songID = listen.songID
			JOIN users ON users.userID = listen.userID
			WHERE listen.userID = ?", [$userID]);
		if ($previous === null || (string)$previous["songID"] === $nextSongID || $previous["historyPaused"]) return;

		$elapsed = max(0, time() - strtotime($previous["startedAt"]));
		if ($elapsed >= self::requiredListenSeconds((int)$previous["songLength"])) return;
		Database::execute("INSERT INTO skips (userID, songID, listenedSeconds, skippedAt) VALUES (?, ?, ?, ?)",
			[$userID, (string)$previous["songID"], $elapsed, date('Y-m-d H:i:s')]);
	}

	/** Seconds a song of the given length must be listened to before it counts as played. */
	public static function requiredListenSeconds(int $songLengthMs): int
	{
		if ($songLengthMs <= 0) return self::LISTEN_MAX_SECONDS;
		return (int)min(floor($songLengthMs / 1000 * self::LISTEN_RATIO), self::LISTEN_MAX_SECONDS);
	}

	/**
	 * Records the play of a listen started with startListen() and queues it for the user's scrobbling services.
	 * @return int|null the playID, null if the user has no such open listen of the song (unknown, replaced by a newer
	 *     listen or already completed)
	 * @throws InvalidArgumentException if the listen was started too recently
	 */
	public static function completeListen(string $listenID, string $songID, string $userID): ?int
	{
		$listen = Database::fetchOne("
			SELECT listen.albumID, listen.startedAt, song.songLength
			FROM listen
			JOIN song ON song.songID = listen.songID
			WHERE listen.listenID = ? AND listen.userID = ? AND listen.songID = ?", [$listenID, $userID, $songID]);
		if ($listen === null) return null;

		$elapsed = time() - strtotime($listen["startedAt"]);
		$required = self::requiredListenSeconds((int)$listen["songLength"]);
		if ($elapsed + self::LISTEN_TOLERANCE_SECONDS < $required) {
			throw new InvalidArgumentException("The song has not been listened to long enough yet ($elapsed of $required seconds)");
		}

		includeController(ControllerType::INTEGRATION_CONTROLLER);
		return Database::transaction(function () use ($listenID, $songID, $userID, $listen) {
			// A parallel request may have completed it in the meantime
			if (Database::execute("DELETE FROM listen WHERE listenID = ?", [$listenID]) === 0) return null;
			$playID = self::recordPlay($songID, $userID, $listen["albumID"] === null ? null : (string)$listen["albumID"]);
			IntegrationController::enqueue($playID, $userID, $listen["startedAt"]);
			return $playID;
		});
	}

	/**
	 * Records a play. $albumID is the album the song was played from. If it is null or does not contain the song,
	 * the song's earliest album is recorded instead (null if the song is on no album).
	 * While the user's history is paused, the play is recorded without the user: it still counts for the song and
	 * album (and is scrobbled), but is not in the user's history and doesn't influence their recommendations.
	 * The API records plays through startListen() and completeListen().
	 * @return int the playID
	 */
	public static function recordPlay(string $songID, ?string $userID, ?string $albumID = null): int
	{
		if ($userID !== null && Database::fetchOne("SELECT 1 FROM users WHERE userID = ? AND historyPaused = TRUE", [$userID]) !== null) {
			$userID = null;
		}
		$row = Database::fetchOne(
			"INSERT INTO plays (songID, albumID, userID, playedDate) VALUES (?, ?, ?, ?) RETURNING playID",
			[$songID, self::resolveAlbumID($songID, $albumID), $userID, date('Y-m-d H:i:s')]
		);
		return (int)$row["playID"];
	}

	/** Deletes listens that were started more than LISTEN_EXPIRY_SECONDS ago. Returns how many there are/were. */
	public static function deleteExpiredListens(bool $apply): int
	{
		$cutoff = date('Y-m-d H:i:s', time() - self::LISTEN_EXPIRY_SECONDS);
		if (!$apply) return (int)Database::fetchOne("SELECT COUNT(*) AS n FROM listen WHERE startedAt < ?", [$cutoff])["n"];
		return Database::execute("DELETE FROM listen WHERE startedAt < ?", [$cutoff]);
	}

	/**
	 * @param string[] $songIDs
	 * @return array<string, int> songID => number of plays, songs without plays are missing (see BaseController::indexBy() regarding keys)
	 */
	public static function countSongPlays(array $songIDs): array
	{
		return self::count("songID", $songIDs);
	}

	/** $column must be a trusted identifier. */
	private static function count(string $column, array $ids): array
	{
		if ($ids === []) return [];
		$rows = Database::fetchAll(
			"SELECT $column, COUNT(*) AS playcount FROM plays WHERE $column IN (" . Database::placeholders(count($ids)) . ") GROUP BY $column",
			$ids
		);

		$counts = [];
		foreach ($rows as $row) $counts[(string)$row[$column]] = (int)$row["playCount"];
		return $counts;
	}

	/**
	 * @param string[] $albumIDs
	 * @return array<string, int> albumID => number of plays, albums without plays are missing
	 */
	public static function countAlbumPlays(array $albumIDs): array
	{
		return self::count("albumID", $albumIDs);
	}

	/** Called before the song is deleted. Also deletes its open listens and plays waiting to be scrobbled. */
	public static function deleteSongPlays(string $songID): void
	{
		Database::execute("DELETE FROM scrobble_queue WHERE playID IN (SELECT playID FROM plays WHERE songID = ?)", [$songID]);
		Database::execute("DELETE FROM listen WHERE songID = ?", [$songID]);
		Database::execute("DELETE FROM plays WHERE songID = ?", [$songID]);
	}

	/**
	 * Called after the album's track list changed: plays and open listens of songs that are no longer on the album lose
	 * the album. The plays still count for their songs.
	 */
	public static function detachRemovedAlbumSongs(string $albumID): void
	{
		$removed = "albumID = ? AND songID NOT IN (SELECT songID FROM in_album WHERE albumID = ?)";
		Database::execute("UPDATE plays SET albumID = NULL WHERE $removed", [$albumID, $albumID]);
		Database::execute("UPDATE listen SET albumID = NULL WHERE $removed", [$albumID, $albumID]);
	}

	/** Called before the album is deleted. The plays still count for their songs. */
	public static function detachAlbum(string $albumID): void
	{
		Database::execute("UPDATE plays SET albumID = NULL WHERE albumID = ?", [$albumID]);
		Database::execute("UPDATE listen SET albumID = NULL WHERE albumID = ?", [$albumID]);
	}

	/**
	 * Called before the user is deleted. The plays still count for their songs and albums, open listens are deleted.
	 * IntegrationController::deleteUser() removes the user's scrobbling services and queue.
	 */
	public static function anonymizeUser(string $userID): void
	{
		Database::execute("DELETE FROM listen WHERE userID = ?", [$userID]);
		Database::execute("UPDATE plays SET userID = NULL WHERE userID = ?", [$userID]);
	}
}
