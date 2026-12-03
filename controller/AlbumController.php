<?php

includeController(ControllerType::BASE_CONTROLLER);
includeController(ControllerType::ARTIST_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeController(ControllerType::DESCRIPTION_CONTROLLER);
includeController(ControllerType::PLAY_CONTROLLER);
includeObject(ObjectType::ALBUM);

/** @extends BaseController<Album> */
class AlbumController extends BaseController
{
	protected const string TABLE = "album";
	protected const string ID = "albumID";
	public const string DEFAULT_SORT = "title";
	public const array SORT_COLUMNS = [
		"albumid" => "album.albumID",
		"title" => "album.title",
		"artistname" => "sort_artist.name",
		"releasedate" => "album.releaseDate",
		"issingle" => "album.isSingle",
		"length" => "album.length",
		"duration" => "album.duration",
		"labelname" => "sort_label.name",
		"catalognumber" => "album.catalogNumber",
		"playcount" => PlayController::ALBUM_PLAYCOUNT_SQL,
	];
	protected const string SORT_JOINS = "
		LEFT JOIN releases_album sort_ra ON sort_ra.albumID = album.albumID AND sort_ra.artistIndex = 0
		LEFT JOIN artist sort_artist ON sort_artist.artistID = sort_ra.artistID
		LEFT JOIN label sort_label ON sort_label.labelID = album.labelID";
	protected const string RANDOM_WHERE = "album.isSingle = FALSE";
	/** Earliest release first, albums without release date last. */
	private const string EARLIEST_FIRST = "(album.releaseDate IS NULL) ASC, album.releaseDate ASC, album.albumID ASC";

	/** @return Album[] */
	public static function getArtistAlbums(string $artistID, ?string $sortBy = "releasedate", string $sortOrder = "DESC", ?int $limit = null, ?int $offset = null): array
	{
		return self::hydrate(self::selectIDs(
			"album.albumID IN (SELECT albumID FROM releases_album WHERE artistID = ?)", [$artistID],
			$sortBy, $sortOrder, $limit, $offset
		));
	}

	/** @return Album[] */
	public static function hydrate(array $ids): array
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return [];
		$placeholders = Database::placeholders(count($ids));

		$rows = self::indexBy(Database::fetchAll("
			SELECT album.*, label.name AS labelName
			FROM album
			LEFT JOIN label ON label.labelID = album.labelID
			WHERE album.albumID IN ($placeholders)", $ids), "albumID");
		$artists = self::groupBy(Database::fetchAll("
			SELECT releases_album.albumID, artist.artistID, artist.name
			FROM releases_album
			JOIN artist ON artist.artistID = releases_album.artistID
			WHERE releases_album.albumID IN ($placeholders)
			ORDER BY releases_album.artistIndex", $ids), "albumID");
		$songs = self::groupBy(Database::fetchAll("
			SELECT albumID, songID FROM in_album
			WHERE albumID IN ($placeholders)
			ORDER BY songIndex", $ids), "albumID");
		$playcounts = PlayController::countAlbumPlays($ids);

		$albums = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$albumArtists = $artists[$id] ?? [];

			$albums[] = new Album(
				(string)$row["albumID"],
				$row["title"] ?? "",
				array_map('strval', array_column($songs[$id] ?? [], "songID")),
				array_column($albumArtists, "name"),
				array_map('strval', array_column($albumArtists, "artistID")),
				(int)$row["length"],
				(int)$row["duration"],
				$row["releaseDate"],
				self::nullableID($row["descriptionID"]),
				(bool)$row["isSingle"],
				self::nullableID($row["labelID"]),
				$row["labelName"],
				$row["catalogNumber"],
				self::nullableID($row["imageID"]),
				$playcounts[$id] ?? 0
			);
		}
		return $albums;
	}

	/** @return Album[] */
	public static function getLabelAlbums(string $labelID, ?string $sortBy = "releasedate", string $sortOrder = "DESC", ?int $limit = null, ?int $offset = null): array
	{
		return self::hydrate(self::selectIDs("album.labelID = ?", [$labelID], $sortBy, $sortOrder, $limit, $offset));
	}

	/**
	 * All albums containing the song, earliest release first.
	 * @return Album[]
	 */
	public static function getSongAlbums(string $songID): array
	{
		return self::hydrate(Database::fetchIDs("
			SELECT in_album.albumID
			FROM in_album
			JOIN album ON album.albumID = in_album.albumID
			WHERE in_album.songID = ?
			ORDER BY " . self::EARLIEST_FIRST, [$songID]));
	}

	/**
	 * The earliest released album containing the song.
	 * @return array{album: Album, index: int}|null index is the song's position on the album
	 */
	public static function getSongAlbum(string $songID): ?array
	{
		$row = Database::fetchOne("
			SELECT in_album.albumID, in_album.songIndex
			FROM in_album
			JOIN album ON album.albumID = in_album.albumID
			WHERE in_album.songID = ?
			ORDER BY " . self::EARLIEST_FIRST . "
			LIMIT 1", [$songID]);
		if ($row === null) return null;

		$album = self::getByID((string)$row["albumID"]);
		return $album === null ? null : ["album" => $album, "index" => (int)$row["songIndex"]];
	}

	/**
	 * ID of the earliest released album containing the song, see getSongAlbum().
	 */
	public static function getSongAlbumID(string $songID): ?string
	{
		$row = Database::fetchOne("
			SELECT in_album.albumID
			FROM in_album
			JOIN album ON album.albumID = in_album.albumID
			WHERE in_album.songID = ?
			ORDER BY " . self::EARLIEST_FIRST . "
			LIMIT 1", [$songID]);
		return $row === null ? null : (string)$row["albumID"];
	}

	/**
	 * Inserts the album with its artist credits and track list. Length and duration are calculated from the songs.
	 * The album's descriptionID is ignored, $description is stored as a new description row instead.
	 * @return string the new albumID
	 */
	public static function insertAlbum(Album $album, ?string $description = null): string
	{
		if ($album->getArtistIDs() === []) throw new InvalidArgumentException("An album needs at least one artist");
		self::assertIDsExist("artist", "artistID", $album->getArtistIDs(), "artist");
		self::assertIDsExist("song", "songID", $album->getSongIDs(), "song");
		if ($album->getLabelID() !== null) self::assertIDsExist("label", "labelID", [$album->getLabelID()], "label");
		if ($album->getImageID() !== null) self::assertIDsExist("image", "imageID", [$album->getImageID()], "image");

		return Database::transaction(function () use ($album, $description) {
			$albumID = Database::generateID("album", "albumID");
			$descriptionID = DescriptionController::insertText($description);
			$releaseDate = $album->getReleaseDate()?->format("Y-m-d");

			Database::execute(
				"INSERT INTO album (albumID, title, length, duration, releaseDate, descriptionID, isSingle, labelID, catalogNumber, imageID)
				VALUES (?, ?, 0, 0, ?, ?, ?, ?, ?, ?)",
				[
					$albumID, $album->getTitle(), $releaseDate, $descriptionID, $album->isSingle(),
					$album->getLabelID(), $album->getCatalogNumber(), $album->getImageID()
				]
			);

			self::insertArtists($albumID, $album->getArtistIDs());
			self::insertSongs($albumID, $album->getSongIDs());

			self::recalculate([$albumID]);
			ArtistController::updateActiveSince($album->getArtistIDs(), $releaseDate);

			return $albumID;
		});
	}

	/** @param string[] $artistIDs credited in this order, duplicates are skipped */
	private static function insertArtists(string $albumID, array $artistIDs): void
	{
		foreach (array_values(array_unique($artistIDs)) as $index => $artistID) {
			Database::execute("INSERT INTO releases_album (artistID, albumID, artistIndex) VALUES (?, ?, ?)", [$artistID, $albumID, $index]);
		}
	}

	/** @param string[] $songIDs in track order, duplicates are skipped */
	private static function insertSongs(string $albumID, array $songIDs): void
	{
		foreach (array_values(array_unique($songIDs)) as $index => $songID) {
			Database::execute("INSERT INTO in_album (songID, albumID, songIndex) VALUES (?, ?, ?)", [$songID, $albumID, $index]);
		}
	}

	/**
	 * Recomputes length (number of songs) and duration (sum of song lengths in ms).
	 * @param string[] $albumIDs
	 */
	public static function recalculate(array $albumIDs): void
	{
		foreach (array_unique($albumIDs) as $albumID) {
			Database::execute("
				UPDATE album SET
					length = (SELECT COUNT(*) FROM in_album WHERE in_album.albumID = ?),
					duration = (SELECT COALESCE(SUM(song.songLength), 0) FROM in_album JOIN song ON song.songID = in_album.songID WHERE in_album.albumID = ?)
				WHERE albumID = ?", [$albumID, $albumID, $albumID]);
		}
	}

	/**
	 * Updates title, release date, single flag, label, catalog number, image and description and replaces the artist
	 * credits and the track list (both in the given order). Length and duration are recalculated, plays of songs that
	 * are no longer on the album lose the album (they still count for the song). The album's descriptionID is ignored,
	 * the description is set to $description (null removes it). The previous image is deleted if nothing references it.
	 */
	public static function updateAlbum(Album $album, ?string $description): void
	{
		$albumID = $album->getAlbumID();
		self::assertIDsExist("album", "albumID", [$albumID], "album");
		if ($album->getArtistIDs() === []) throw new InvalidArgumentException("An album needs at least one artist");
		self::assertIDsExist("artist", "artistID", $album->getArtistIDs(), "artist");
		self::assertIDsExist("song", "songID", $album->getSongIDs(), "song");
		if ($album->getLabelID() !== null) self::assertIDsExist("label", "labelID", [$album->getLabelID()], "label");
		if ($album->getImageID() !== null) self::assertIDsExist("image", "imageID", [$album->getImageID()], "image");

		Database::transaction(function () use ($album, $albumID, $description) {
			$current = Database::fetchOne("SELECT imageID, descriptionID FROM album WHERE albumID = ?", [$albumID]);
			$oldImageID = self::nullableID($current["imageID"]);
			$oldDescriptionID = self::nullableID($current["descriptionID"]);
			$descriptionID = DescriptionController::updateText($oldDescriptionID, $description);
			$releaseDate = $album->getReleaseDate()?->format("Y-m-d");

			Database::execute(
				"UPDATE album SET title = ?, releaseDate = ?, descriptionID = ?, isSingle = ?, labelID = ?, catalogNumber = ?, imageID = ?
				WHERE albumID = ?",
				[
					$album->getTitle(), $releaseDate, $descriptionID, $album->isSingle(), $album->getLabelID(),
					$album->getCatalogNumber(), $album->getImageID(), $albumID
				]
			);
			Database::execute("DELETE FROM releases_album WHERE albumID = ?", [$albumID]);
			self::insertArtists($albumID, $album->getArtistIDs());
			Database::execute("DELETE FROM in_album WHERE albumID = ?", [$albumID]);
			self::insertSongs($albumID, $album->getSongIDs());
			PlayController::detachRemovedAlbumSongs($albumID);

			self::recalculate([$albumID]);
			ArtistController::updateActiveSince($album->getArtistIDs(), $releaseDate);

			if ($descriptionID === null) DescriptionController::deleteText($oldDescriptionID);
			if ($oldImageID !== $album->getImageID()) ImageController::deleteIfUnused($oldImageID);
		});
	}

	/**
	 * Deletes the album, its description and its image (if unused elsewhere). The songs themselves are kept,
	 * and so are their plays (without the album).
	 */
	public static function deleteAlbum(string $albumID): void
	{
		Database::transaction(function () use ($albumID) {
			$row = Database::fetchOne("SELECT imageID, descriptionID FROM album WHERE albumID = ?", [$albumID]);
			if ($row === null) return;

			PlayController::detachAlbum($albumID);
			Database::execute("DELETE FROM in_album WHERE albumID = ?", [$albumID]);
			Database::execute("DELETE FROM releases_album WHERE albumID = ?", [$albumID]);
			Database::execute("DELETE FROM album WHERE albumID = ?", [$albumID]);
			DescriptionController::deleteText(self::nullableID($row["descriptionID"]));

			ImageController::deleteIfUnused(self::nullableID($row["imageID"]));
		});
	}

	/**
	 * Albums on which the given artist is the only credited artist.
	 * @return string[]
	 */
	public static function getSoleArtistAlbumIDs(string $artistID): array
	{
		return Database::fetchIDs("
			SELECT albumID FROM releases_album
			WHERE artistID = ?
			AND albumID NOT IN (SELECT albumID FROM releases_album WHERE artistID <> ?)", [$artistID, $artistID]);
	}

	protected static function searchCondition(string $word): array
	{
		return [
			"LOWER(album.title) LIKE LOWER(?) OR LOWER(album.catalogNumber) = LOWER(?) OR album.albumID = LOWER(?)
			OR album.albumID IN (
				SELECT releases_album.albumID FROM releases_album
				JOIN artist ON artist.artistID = releases_album.artistID
				WHERE LOWER(artist.name) LIKE LOWER(?))
			OR album.albumID IN (
				SELECT in_album.albumID FROM in_album
				JOIN song ON song.songID = in_album.songID
				WHERE LOWER(song.title) LIKE LOWER(?))
			OR album.labelID IN (SELECT labelID FROM label WHERE LOWER(label.name) LIKE LOWER(?))",
			[self::like($word), $word, $word, self::like($word), self::like($word), self::like($word)],
		];
	}
}
