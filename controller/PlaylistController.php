<?php

includeController(ControllerType::BASE_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeObject(ObjectType::PLAYLIST);

/**
 * Playlists come in two kinds: normal ones and every user's Liked Music (kind "likes"), which is created with the
 * user, private by default, sorted by the date songs were added (newest first) and can't be deleted or renamed.
 *
 * Private playlists (isPublic = FALSE) are only visible to their creator and admins, so use the *Visible* methods
 * (not getList()/search()/getRandom()) for anything other users see.
 *
 * @extends BaseController<Playlist>
 */
class PlaylistController extends BaseController
{
	protected const string TABLE = "playlist";
	protected const string ID = "playlistID";
	public const string DEFAULT_SORT = "name";
	public const array SORT_COLUMNS = [
		"playlistid" => "playlist.playlistID",
		"name" => "playlist.name",
		"length" => "playlist.length",
		"duration" => "playlist.duration",
		"creatorid" => "playlist.creatorID",
		"creatorname" => "sort_user.username",
	];
	protected const string SORT_JOINS = "LEFT JOIN users sort_user ON sort_user.userID = playlist.creatorID";

	public const string KIND_NORMAL = "normal";
	public const string KIND_LIKES = "likes";
	/** Can be used instead of the ID of the current user's Liked Music, e.g. /api/v1/playlists/LM or view/playlist.php?id=LM. */
	public const string LIKES_ALIAS = "LM";
	public const string LIKES_NAME = "Liked Music";

	public static function getPlaylistByID(string $playlistID): ?Playlist
	{
		return self::getByID($playlistID);
	}

	/**
	 * Resolves LIKES_ALIAS (case-insensitive) to the ID of $userID's Liked Music, other IDs are only normalized.
	 * Null for LIKES_ALIAS without a user.
	 */
	public static function resolveID(string $id, ?string $userID): ?string
	{
		if (strtoupper($id) !== self::LIKES_ALIAS) return Database::normalizeID($id);
		return $userID === null ? null : self::getLikesPlaylistID($userID);
	}

	/**
	 * ID of the user's Liked Music. Created if it is missing (every user should have one, see UserController::insertUser()).
	 */
	public static function getLikesPlaylistID(string $userID): string
	{
		$row = Database::fetchOne("SELECT playlistID FROM playlist WHERE creatorID = ? AND kind = ?", [$userID, self::KIND_LIKES]);
		return $row !== null ? (string)$row["playlistID"] : self::createLikesPlaylist($userID);
	}

	/**
	 * Creates the user's (private) Liked Music. The database allows only one per user.
	 * @return string the new playlistID
	 */
	public static function createLikesPlaylist(string $userID): string
	{
		$playlistID = Database::generateID("playlist", "playlistID");
		Database::execute(
			"INSERT INTO playlist (playlistID, name, length, duration, isPublic, kind, imageID, creatorID) VALUES (?, ?, 0, 0, ?, ?, NULL, ?)",
			[$playlistID, self::LIKES_NAME, false, self::KIND_LIKES, $userID]
		);
		return $playlistID;
	}

	/** Public playlists are visible to everyone, private ones only to their creator and admins. */
	public static function isVisibleTo(Playlist $playlist, ?string $userID, bool $isAdmin): bool
	{
		return $playlist->isPublic() || $isAdmin || ($userID !== null && $playlist->getCreatorID() === $userID);
	}

	/** @return Playlist[] see visibleCondition() */
	public static function getVisibleList(?string $userID, bool $includePrivate, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		[$where, $params] = self::visibleCondition($userID, $includePrivate);
		return self::hydrate(self::selectIDs($where, $params, $sortBy, $sortOrder, $limit, $offset));
	}

	/**
	 * Condition for the playlists listed to a user: the public ones and their own. $includePrivate lists every playlist (admins).
	 * @return array{0: string, 1: array}
	 */
	private static function visibleCondition(?string $userID, bool $includePrivate): array
	{
		if ($includePrivate) return ["1 = 1", []];
		if ($userID === null) return ["playlist.isPublic = TRUE", []];
		return ["(playlist.isPublic = TRUE OR playlist.creatorID = ?)", [$userID]];
	}

	/** @return Playlist[] */
	public static function hydrate(array $ids): array
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return [];
		$placeholders = Database::placeholders(count($ids));

		$rows = self::indexBy(Database::fetchAll("
			SELECT playlist.*, users.username AS creatorName
			FROM playlist
			LEFT JOIN users ON users.userID = playlist.creatorID
			WHERE playlist.playlistID IN ($placeholders)", $ids), "playlistID");
		$songs = self::groupBy(Database::fetchAll("
			SELECT playlistID, songID, songIndex, addDate FROM in_playlist
			WHERE playlistID IN ($placeholders)
			ORDER BY songIndex", $ids), "playlistID");

		$playlists = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$playlistSongs = $songs[$id] ?? [];

			// Liked Music: most recently added first. "Y-m-d H:i:s" strings sort chronologically.
			if ($row["kind"] === self::KIND_LIKES) {
				usort($playlistSongs, fn(array $a, array $b) => [$b["addDate"], (int)$b["songIndex"]] <=> [$a["addDate"], (int)$a["songIndex"]]);
			}

			$playlists[] = new Playlist(
				(string)$row["playlistID"],
				$row["name"] ?? "",
				array_map('strval', array_column($playlistSongs, "songID")),
				(int)$row["length"],
				(int)$row["duration"],
				self::nullableID($row["imageID"]),
				self::nullableID($row["creatorID"]),
				$row["creatorName"],
				(bool)$row["isPublic"],
				(string)$row["kind"]
			);
		}
		return $playlists;
	}

	/** @return Playlist[] see visibleCondition() and search() */
	public static function searchVisible(string $query, ?string $userID, bool $includePrivate, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		[$visibleWhere, $visibleParams] = self::visibleCondition($userID, $includePrivate);
		[$searchWhere, $searchParams] = self::searchWhere($query);
		return self::hydrate(self::selectIDs("$visibleWhere AND $searchWhere", [...$visibleParams, ...$searchParams], $sortBy, $sortOrder, $limit, $offset));
	}

	/**
	 * Random public playlists and the user's own ones, e.g. the recommendations on the home page.
	 * Liked Music is never included, not even when it is public.
	 * @return Playlist[]
	 */
	public static function getRandomVisible(?string $userID, int $limit = 10): array
	{
		[$where, $params] = self::visibleCondition($userID, false);
		$params[] = self::KIND_LIKES;
		$params[] = max(0, $limit);
		return self::hydrate(Database::fetchIDs(
			"SELECT playlist.playlistID FROM playlist WHERE $where AND playlist.kind <> ? ORDER BY RANDOM() LIMIT ?",
			$params
		));
	}

	/**
	 * The user's playlists. Other users (except admins) only get the public ones.
	 * @return Playlist[]
	 */
	public static function getUserPlaylists(string $userID, ?string $viewerID, bool $viewerIsAdmin, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		$where = "playlist.creatorID = ?";
		if ($viewerID !== $userID && !$viewerIsAdmin) $where .= " AND playlist.isPublic = TRUE";
		return self::hydrate(self::selectIDs($where, [$userID], $sortBy, $sortOrder, $limit, $offset));
	}

	/**
	 * Creates a normal playlist. Length and duration are calculated from the songs.
	 * @return string the new playlistID
	 */
	public static function insertPlaylist(Playlist $playlist): string
	{
		if ($playlist->getCreatorID() !== null) self::assertIDsExist("users", "userID", [$playlist->getCreatorID()], "user");
		self::assertIDsExist("song", "songID", $playlist->getSongIDs(), "song");
		if ($playlist->getImageID() !== null) self::assertIDsExist("image", "imageID", [$playlist->getImageID()], "image");

		return Database::transaction(function () use ($playlist) {
			$playlistID = Database::generateID("playlist", "playlistID");
			Database::execute(
				"INSERT INTO playlist (playlistID, name, length, duration, isPublic, kind, imageID, creatorID) VALUES (?, ?, 0, 0, ?, ?, ?, ?)",
				[$playlistID, $playlist->getName(), $playlist->isPublic(), self::KIND_NORMAL, $playlist->getImageID(), $playlist->getCreatorID()]
			);

			self::insertSongs($playlistID, $playlist->getSongIDs());
			self::recalculate([$playlistID]);
			return $playlistID;
		});
	}

	/** @return string[] song IDs in playlist order (Liked Music: most recently added first), empty if the playlist does not exist */
	public static function getSongIDs(string $playlistID): array
	{
		return self::getByID($playlistID)?->getSongIDs() ?? [];
	}

	/**
	 * Inserts the songs in the given order, added now unless $addDates (songID => "Y-m-d H:i:s") has their date.
	 * @param string[] $songIDs
	 */
	private static function insertSongs(string $playlistID, array $songIDs, array $addDates = []): void
	{
		$now = self::now();
		foreach (array_values(array_unique($songIDs)) as $index => $songID) {
			Database::execute(
				"INSERT INTO in_playlist (songID, playlistID, songIndex, addDate) VALUES (?, ?, ?, ?)",
				[$songID, $playlistID, $index, $addDates[$songID] ?? $now]
			);
		}
	}

	/** Computed in PHP like the other dates (see Database), "Y-m-d H:i:s". */
	private static function now(): string
	{
		return date('Y-m-d H:i:s');
	}

	/**
	 * Recomputes length (number of songs) and duration (sum of song lengths in ms).
	 * @param string[] $playlistIDs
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
	 * Updates name, image and visibility and replaces the songs (in the given order, songs that stay keep the date they
	 * were added). Length and duration are recalculated, the previous image is deleted if nothing references it anymore.
	 * The creator and the kind can't be changed, and neither can the name and image of Liked Music.
	 */
	public static function updatePlaylist(Playlist $playlist): void
	{
		$playlistID = $playlist->getPlaylistID();
		self::assertIDsExist("playlist", "playlistID", [$playlistID], "playlist");
		self::assertIDsExist("song", "songID", $playlist->getSongIDs(), "song");
		if ($playlist->getImageID() !== null) self::assertIDsExist("image", "imageID", [$playlist->getImageID()], "image");

		Database::transaction(function () use ($playlist, $playlistID) {
			$current = Database::fetchOne("SELECT name, imageID, kind FROM playlist WHERE playlistID = ?", [$playlistID]);
			$oldImageID = self::nullableID($current["imageID"]);
			if ($current["kind"] === self::KIND_LIKES && ($playlist->getName() !== $current["name"] || $playlist->getImageID() !== $oldImageID)) {
				throw new InvalidArgumentException("The name and image of " . self::LIKES_NAME . " can't be changed");
			}

			Database::execute(
				"UPDATE playlist SET name = ?, imageID = ?, isPublic = ? WHERE playlistID = ?",
				[$playlist->getName(), $playlist->getImageID(), $playlist->isPublic(), $playlistID]
			);

			$addDates = [];
			foreach (Database::fetchAll("SELECT songID, addDate FROM in_playlist WHERE playlistID = ?", [$playlistID]) as $row) {
				$addDates[(string)$row["songID"]] = $row["addDate"];
			}
			Database::execute("DELETE FROM in_playlist WHERE playlistID = ?", [$playlistID]);
			self::insertSongs($playlistID, $playlist->getSongIDs(), $addDates);

			self::recalculate([$playlistID]);
			if ($oldImageID !== $playlist->getImageID()) ImageController::deleteIfUnused($oldImageID);
		});
	}

	/**
	 * Appends the song to the end of the playlist (for Liked Music: to the top, it is sorted by date).
	 * @return bool false if the song already is in the playlist
	 */
	public static function addSong(string $playlistID, string $songID): bool
	{
		self::assertIDsExist("playlist", "playlistID", [$playlistID], "playlist");
		self::assertIDsExist("song", "songID", [$songID], "song");

		return Database::transaction(function () use ($playlistID, $songID) {
			if (Database::fetchOne("SELECT 1 FROM in_playlist WHERE playlistID = ? AND songID = ?", [$playlistID, $songID]) !== null) return false;

			$nextIndex = (int)Database::fetchOne("SELECT COALESCE(MAX(songIndex) + 1, 0) AS nextIndex FROM in_playlist WHERE playlistID = ?", [$playlistID])["nextIndex"];
			Database::execute(
				"INSERT INTO in_playlist (songID, playlistID, songIndex, addDate) VALUES (?, ?, ?, ?)",
				[$songID, $playlistID, $nextIndex, self::now()]
			);
			self::recalculate([$playlistID]);
			return true;
		});
	}

	/**
	 * @return bool false if the song was not in the playlist
	 */
	public static function removeSong(string $playlistID, string $songID): bool
	{
		return Database::transaction(function () use ($playlistID, $songID) {
			$removed = Database::execute("DELETE FROM in_playlist WHERE playlistID = ? AND songID = ?", [$playlistID, $songID]) > 0;
			if ($removed) self::recalculate([$playlistID]);
			return $removed;
		});
	}

	/**
	 * @param bool $includingLikes Liked Music can only be deleted together with its user (UserController::deleteUser())
	 * @throws InvalidArgumentException for Liked Music without $includingLikes
	 */
	public static function deletePlaylist(string $playlistID, bool $includingLikes = false): void
	{
		Database::transaction(function () use ($playlistID, $includingLikes) {
			$row = Database::fetchOne("SELECT imageID, kind FROM playlist WHERE playlistID = ?", [$playlistID]);
			if ($row === null) return;
			if ($row["kind"] === self::KIND_LIKES && !$includingLikes) throw new InvalidArgumentException(self::LIKES_NAME . " can't be deleted");

			Database::execute("DELETE FROM in_playlist WHERE playlistID = ?", [$playlistID]);
			Database::execute("DELETE FROM playlist WHERE playlistID = ?", [$playlistID]);

			ImageController::deleteIfUnused(self::nullableID($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		return [
			"LOWER(playlist.name) LIKE LOWER(?) OR playlist.playlistID = LOWER(?)
			OR playlist.creatorID IN (SELECT userID FROM users WHERE LOWER(users.username) LIKE LOWER(?))",
			[self::like($word), $word, self::like($word)],
		];
	}
}
