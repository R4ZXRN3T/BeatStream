<?php

includeController(ControllerType::DATABASE);

/**
 * The plays table: one row per listen, with the album the song was played from.
 * Song and album play counts are counted from it.
 */
class PlayController
{
	/** Play count of the song in the current row, for SongController::SORT_COLUMNS. */
	public const SONG_PLAYCOUNT_SQL = "(SELECT COUNT(*) FROM plays WHERE plays.songID = song.songID)";
	/** Play count of the album in the current row, for AlbumController::SORT_COLUMNS. */
	public const ALBUM_PLAYCOUNT_SQL = "(SELECT COUNT(*) FROM plays WHERE plays.albumID = album.albumID)";

	/**
	 * Records a play. $albumID is the album the song was played from. If it is null or does not contain the song,
	 * the song's earliest album is recorded instead (null if the song is on no album).
	 */
	public static function recordPlay(string $songID, ?string $userID, ?string $albumID = null): void
	{
		if ($albumID !== null && Database::fetchOne("SELECT 1 FROM in_album WHERE songID = ? AND albumID = ? LIMIT 1", [$songID, $albumID]) === null) {
			$albumID = null;
		}
		if ($albumID === null) {
			includeController(ControllerType::ALBUM_CONTROLLER);
			$albumID = AlbumController::getSongAlbumID($songID);
		}

		Database::execute(
			"INSERT INTO plays (songID, albumID, userID, playedDate) VALUES (?, ?, ?, ?)",
			[$songID, $albumID, $userID, date('Y-m-d H:i:s')]
		);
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
		foreach ($rows as $row) $counts[(string)$row[$column]] = (int)$row["playcount"];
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

	/** Called before the song is deleted. */
	public static function deleteSongPlays(string $songID): void
	{
		Database::execute("DELETE FROM plays WHERE songID = ?", [$songID]);
	}

	/** Called before the album is deleted. The plays still count for their songs. */
	public static function detachAlbum(string $albumID): void
	{
		Database::execute("UPDATE plays SET albumID = NULL WHERE albumID = ?", [$albumID]);
	}

	/** Called before the user is deleted. The plays still count for their songs and albums. */
	public static function anonymizeUser(string $userID): void
	{
		Database::execute("UPDATE plays SET userID = NULL WHERE userID = ?", [$userID]);
	}
}
