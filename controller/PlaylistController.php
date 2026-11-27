<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/BaseController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/ImageController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/objects/Playlist.php";

class PlaylistController extends BaseController
{
	protected const TABLE = "playlist";
	protected const ID = "playlistID";
	public const DEFAULT_SORT = "name";
	public const SORT_COLUMNS = [
		"playlistid" => "playlist.playlistID",
		"name" => "playlist.name",
		"length" => "playlist.length",
		"duration" => "playlist.duration",
		"creatorid" => "playlist.creatorID",
		"creatorname" => "sort_user.username",
	];
	protected const SORT_JOINS = "LEFT JOIN user sort_user ON sort_user.userID = playlist.creatorID";

	public static function getPlaylistByID(int $playlistID): ?Playlist
	{
		return self::getByID($playlistID);
	}

	/** @return Playlist[] */
	public static function getUserPlaylists(int $userID, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		return self::hydrate(self::selectIDs("playlist.creatorID = ?", [$userID], $sortBy, $sortOrder, $limit, $offset));
	}

	/** @return Playlist[] */
	public static function hydrate(array $ids): array
	{
		$ids = array_values(array_unique(array_map('intval', $ids)));
		if ($ids === []) return [];
		$placeholders = Database::placeholders(count($ids));

		$rows = self::indexBy(Database::fetchAll("
			SELECT playlist.*, user.username AS creatorName
			FROM playlist
			LEFT JOIN user ON user.userID = playlist.creatorID
			WHERE playlist.playlistID IN ($placeholders)", $ids), "playlistID");
		$songs = self::groupBy(Database::fetchAll("
			SELECT playlistID, songID FROM in_playlist
			WHERE playlistID IN ($placeholders)
			ORDER BY songIndex", $ids), "playlistID");

		$playlists = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$playlists[] = new Playlist(
				(int)$row["playlistID"],
				$row["name"] ?? "",
				array_map('intval', array_column($songs[$id] ?? [], "songID")),
				(int)$row["length"],
				(int)$row["duration"],
				self::nullableInt($row["imageID"]),
				self::nullableInt($row["creatorID"]),
				$row["creatorName"]
			);
		}
		return $playlists;
	}

	/**
	 * Length and duration are calculated from the songs.
	 * @return int the new playlistID
	 */
	public static function insertPlaylist(Playlist $playlist): int
	{
		if ($playlist->getCreatorID() !== null) self::assertIDsExist("user", "userID", [$playlist->getCreatorID()], "user");
		self::assertIDsExist("song", "songID", $playlist->getSongIDs(), "song");
		if ($playlist->getImageID() !== null) self::assertIDsExist("image", "imageID", [$playlist->getImageID()], "image");

		return Database::transaction(function () use ($playlist) {
			$playlistID = Database::generateID("playlist", "playlistID");
			Database::execute(
				"INSERT INTO playlist (playlistID, name, length, duration, imageID, creatorID) VALUES (?, ?, 0, 0, ?, ?)",
				[$playlistID, $playlist->getName(), $playlist->getImageID(), $playlist->getCreatorID()]
			);

			foreach (array_values(array_unique($playlist->getSongIDs())) as $index => $songID) {
				Database::execute("INSERT INTO in_playlist (songID, playlistID, songIndex) VALUES (?, ?, ?)", [$songID, $playlistID, $index]);
			}

			self::recalculate([$playlistID]);
			return $playlistID;
		});
	}

	/**
	 * Recomputes length (number of songs) and duration (sum of song lengths in ms).
	 * @param int[] $playlistIDs
	 */
	public static function recalculate(array $playlistIDs): void
	{
		foreach (array_unique($playlistIDs) as $playlistID) {
			Database::execute("
				UPDATE playlist SET
					length = (SELECT COUNT(*) FROM in_playlist WHERE in_playlist.playlistID = ?),
					duration = (SELECT COALESCE(SUM(song.songLength), 0) FROM in_playlist JOIN song ON song.songID = in_playlist.songID WHERE in_playlist.playlistID = ?)
				WHERE playlistID = ?", [$playlistID, $playlistID, $playlistID]);
		}
	}

	/**
	 * Updates name and image and replaces the songs (in the given order). Length and duration are recalculated,
	 * the previous image is deleted if nothing references it anymore. The creator can't be changed.
	 */
	public static function updatePlaylist(Playlist $playlist): void
	{
		$playlistID = $playlist->getPlaylistID();
		self::assertIDsExist("playlist", "playlistID", [$playlistID], "playlist");
		self::assertIDsExist("song", "songID", $playlist->getSongIDs(), "song");
		if ($playlist->getImageID() !== null) self::assertIDsExist("image", "imageID", [$playlist->getImageID()], "image");

		Database::transaction(function () use ($playlist, $playlistID) {
			$oldImageID = self::nullableInt(Database::fetchOne("SELECT imageID FROM playlist WHERE playlistID = ?", [$playlistID])["imageID"]);

			Database::execute("UPDATE playlist SET name = ?, imageID = ? WHERE playlistID = ?", [$playlist->getName(), $playlist->getImageID(), $playlistID]);

			Database::execute("DELETE FROM in_playlist WHERE playlistID = ?", [$playlistID]);
			foreach (array_values(array_unique($playlist->getSongIDs())) as $index => $songID) {
				Database::execute("INSERT INTO in_playlist (songID, playlistID, songIndex) VALUES (?, ?, ?)", [$songID, $playlistID, $index]);
			}

			self::recalculate([$playlistID]);
			if ($oldImageID !== $playlist->getImageID()) ImageController::deleteIfUnused($oldImageID);
		});
	}

	/**
	 * Appends the song to the end of the playlist.
	 * @return bool false if the song already is in the playlist
	 */
	public static function addSong(int $playlistID, int $songID): bool
	{
		self::assertIDsExist("playlist", "playlistID", [$playlistID], "playlist");
		self::assertIDsExist("song", "songID", [$songID], "song");

		return Database::transaction(function () use ($playlistID, $songID) {
			if (Database::fetchOne("SELECT 1 FROM in_playlist WHERE playlistID = ? AND songID = ?", [$playlistID, $songID]) !== null) return false;

			$nextIndex = (int)Database::fetchOne("SELECT COALESCE(MAX(songIndex) + 1, 0) AS nextIndex FROM in_playlist WHERE playlistID = ?", [$playlistID])["nextIndex"];
			Database::execute("INSERT INTO in_playlist (songID, playlistID, songIndex) VALUES (?, ?, ?)", [$songID, $playlistID, $nextIndex]);
			self::recalculate([$playlistID]);
			return true;
		});
	}

	/**
	 * @return bool false if the song was not in the playlist
	 */
	public static function removeSong(int $playlistID, int $songID): bool
	{
		return Database::transaction(function () use ($playlistID, $songID) {
			$removed = Database::execute("DELETE FROM in_playlist WHERE playlistID = ? AND songID = ?", [$playlistID, $songID]) > 0;
			if ($removed) self::recalculate([$playlistID]);
			return $removed;
		});
	}

	public static function deletePlaylist(int $playlistID): void
	{
		Database::transaction(function () use ($playlistID) {
			$row = Database::fetchOne("SELECT imageID FROM playlist WHERE playlistID = ?", [$playlistID]);
			if ($row === null) return;

			Database::execute("DELETE FROM in_playlist WHERE playlistID = ?", [$playlistID]);
			Database::execute("DELETE FROM playlist WHERE playlistID = ?", [$playlistID]);

			ImageController::deleteIfUnused(self::nullableInt($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		return [
			"playlist.name LIKE ? OR playlist.playlistID = ?
			OR playlist.creatorID IN (SELECT userID FROM user WHERE user.username LIKE ?)",
			[self::like($word), (int)$word, self::like($word)],
		];
	}
}
