<?php

includeController(ControllerType::BASE_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeController(ControllerType::DESCRIPTION_CONTROLLER);
includeObject(ObjectType::ARTIST);

/** @extends BaseController<Artist> */
class ArtistController extends BaseController
{
	protected const TABLE = "artist";
	protected const ID = "artistID";
	public const DEFAULT_SORT = "name";
	public const SORT_COLUMNS = [
		"artistid" => "artist.artistID",
		"name" => "artist.name",
		"activesince" => "artist.activeSince",
		"userid" => "artist.userID",
	];

	/** @return Artist[] */
	public static function hydrate(array $ids): array
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return [];

		$rows = self::indexBy(Database::fetchAll(
			"SELECT * FROM artist WHERE artistID IN (" . Database::placeholders(count($ids)) . ")", $ids
		), "artistID");

		$artists = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$artists[] = new Artist(
				(string)$row["artistID"],
				$row["name"],
				$row["activeSince"],
				self::nullableID($row["descriptionID"]),
				self::nullableID($row["imageID"]),
				self::nullableID($row["userID"])
			);
		}
		return $artists;
	}

	public static function getArtistByID(string $artistID): ?Artist
	{
		return self::getByID($artistID);
	}

	/**
	 * The artist's descriptionID is ignored, $description is stored as a new description row instead.
	 * @return string the new artistID
	 * @throws InvalidArgumentException if the linked user does not exist or already has an artist profile
	 */
	public static function insertArtist(Artist $artist, ?string $description = null): string
	{
		$userID = $artist->getUserID();
		if ($userID !== null) {
			self::assertIDsExist("users", "userID", [$userID], "user");
			if (self::getArtistByUserID($userID) !== null) throw new InvalidArgumentException("User $userID already has an artist profile");
		}
		if ($artist->getImageID() !== null) self::assertIDsExist("image", "imageID", [$artist->getImageID()], "image");

		return Database::transaction(function () use ($artist, $userID, $description) {
			$artistID = Database::generateID("artist", "artistID");
			$descriptionID = DescriptionController::insertText($description);
			Database::execute(
				"INSERT INTO artist (artistID, name, activeSince, descriptionID, imageID, userID) VALUES (?, ?, ?, ?, ?, ?)",
				[$artistID, $artist->getName(), $artist->getActiveSince()?->format("Y-m-d"), $descriptionID, $artist->getImageID(), $userID]
			);
			if ($userID !== null) Database::execute("UPDATE users SET isArtist = TRUE WHERE userID = ?", [$userID]);
			return $artistID;
		});
	}

	public static function getArtistByUserID(string $userID): ?Artist
	{
		$artistID = Database::fetchOne("SELECT artistID FROM artist WHERE userID = ? LIMIT 1", [$userID])["artistID"] ?? null;
		return $artistID === null ? null : self::getByID((string)$artistID);
	}

	/**
	 * Moves activeSince back to $releaseDate for every artist that has no earlier date yet.
	 * @param string[] $artistIDs
	 */
	public static function updateActiveSince(array $artistIDs, ?string $releaseDate): void
	{
		if ($releaseDate === null) return;
		foreach (array_unique($artistIDs) as $artistID) {
			Database::execute(
				"UPDATE artist SET activeSince = ? WHERE artistID = ? AND (activeSince IS NULL OR activeSince > ?)",
				[$releaseDate, $artistID, $releaseDate]
			);
		}
	}

	/**
	 * Deletes the artist. Songs and albums on which they are the only credited artist are deleted,
	 * on collaborations only their credit is removed.
	 */
	public static function deleteArtist(string $artistID): void
	{
		includeController(ControllerType::SONG_CONTROLLER);
		includeController(ControllerType::ALBUM_CONTROLLER);

		Database::transaction(function () use ($artistID) {
			$row = Database::fetchOne("SELECT imageID, userID, descriptionID FROM artist WHERE artistID = ?", [$artistID]);
			if ($row === null) return;

			foreach (AlbumController::getSoleArtistAlbumIDs($artistID) as $albumID) AlbumController::deleteAlbum($albumID);
			foreach (SongController::getSoleArtistSongIDs($artistID) as $songID) SongController::deleteSong($songID);

			Database::execute("DELETE FROM releases_song WHERE artistID = ?", [$artistID]);
			Database::execute("DELETE FROM releases_album WHERE artistID = ?", [$artistID]);
			Database::execute("DELETE FROM artist WHERE artistID = ?", [$artistID]);
			DescriptionController::deleteText(self::nullableID($row["descriptionID"]));

			if ($row["userID"] !== null) Database::execute("UPDATE users SET isArtist = FALSE WHERE userID = ?", [(string)$row["userID"]]);
			ImageController::deleteIfUnused(self::nullableID($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		return ["LOWER(artist.name) LIKE LOWER(?) OR artist.artistID = LOWER(?)", [self::like($word), $word]];
	}
}
