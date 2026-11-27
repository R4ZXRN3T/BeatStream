<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/BaseController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/ArtistController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/AlbumController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/PlaylistController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/AudioController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/ImageController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/LyricsController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/objects/Song.php";

class SongController extends BaseController
{
	protected const TABLE = "song";
	protected const ID = "songID";
	public const DEFAULT_SORT = "title";
	public const SORT_COLUMNS = [
		"songid" => "song.songID",
		"title" => "song.title",
		"artistname" => "sort_artist.name",
		"genre" => "song.genre",
		"releasedate" => "song.releaseDate",
		"length" => "song.songLength",
		"playcount" => "CAST(song.playcount AS UNSIGNED)",
		"isrc" => "song.ISRC",
	];
	protected const SORT_JOINS = "
		LEFT JOIN releases_song sort_rs ON sort_rs.songID = song.songID AND sort_rs.artistIndex = 0
		LEFT JOIN artist sort_artist ON sort_artist.artistID = sort_rs.artistID";

	public static function getSongByID(int $songID): ?Song
	{
		return self::getByID($songID);
	}

	/** @return Song[] in track order */
	public static function getAlbumSongs(int $albumID): array
	{
		return self::hydrate(Database::fetchIDs("SELECT songID FROM in_album WHERE albumID = ? ORDER BY songIndex", [$albumID]));
	}

	/** @return Song[] */
	public static function hydrate(array $ids): array
	{
		$ids = array_values(array_unique(array_map('intval', $ids)));
		if ($ids === []) return [];
		$placeholders = Database::placeholders(count($ids));

		$rows = self::indexBy(Database::fetchAll("SELECT * FROM song WHERE songID IN ($placeholders)", $ids), "songID");
		$artists = self::groupBy(Database::fetchAll("
			SELECT releases_song.songID, artist.artistID, artist.name
			FROM releases_song
			JOIN artist ON artist.artistID = releases_song.artistID
			WHERE releases_song.songID IN ($placeholders)
			ORDER BY releases_song.artistIndex", $ids), "songID");

		$songs = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$songArtists = $artists[$id] ?? [];

			$songs[] = new Song(
				(int)$row["songID"],
				$row["title"],
				array_column($songArtists, "name"),
				array_map('intval', array_column($songArtists, "artistID")),
				$row["genre"],
				$row["releaseDate"],
				(int)$row["songLength"],
				self::nullableInt($row["audioID"]),
				self::nullableInt($row["imageID"]),
				$row["ISRC"],
				self::nullableInt($row["lyricsID"]),
				(int)($row["playcount"] ?? 0)
			);
		}
		return $songs;
	}

	/** @return Song[] in playlist order */
	public static function getPlaylistSongs(int $playlistID): array
	{
		return self::hydrate(Database::fetchIDs("SELECT songID FROM in_playlist WHERE playlistID = ? ORDER BY songIndex", [$playlistID]));
	}

	/** @return Song[] every song the artist is credited on */
	public static function getArtistSongs(int $artistID, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		return self::hydrate(self::selectIDs(
			"song.songID IN (SELECT songID FROM releases_song WHERE artistID = ?)", [$artistID],
			$sortBy, $sortOrder, $limit, $offset
		));
	}

	/**
	 * Inserts the song and its artist credits. The song's audioID and imageID must already exist
	 * (see AudioController::insertAudio() and ImageController::insertImage()).
	 * The song's lyricsID is ignored, $lyrics (plain text or LRC) is stored as a new lyrics row instead.
	 *
	 * @return int the new songID
	 */
	public static function insertSong(Song $song, ?string $lyrics = null): int
	{
		if ($song->getArtistIDs() === []) throw new InvalidArgumentException("A song needs at least one artist");
		self::assertIDsExist("artist", "artistID", $song->getArtistIDs(), "artist");
		if ($song->getAudioID() !== null) self::assertIDsExist("audio", "audioID", [$song->getAudioID()], "audio");
		if ($song->getImageID() !== null) self::assertIDsExist("image", "imageID", [$song->getImageID()], "image");

		return Database::transaction(function () use ($song, $lyrics) {
			$songID = Database::generateID("song", "songID");
			$lyricsID = LyricsController::insertText($lyrics);
			$releaseDate = $song->getReleaseDate()?->format("Y-m-d");

			Database::execute(
				"INSERT INTO song (songID, title, genre, releaseDate, songLength, audioID, imageID, ISRC, lyricsID, playcount)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
				[
					$songID, $song->getTitle(), $song->getGenre(), $releaseDate, $song->getSongLength(),
					$song->getAudioID(), $song->getImageID(), $song->getIsrc(), $lyricsID, $song->getPlaycount()
				]
			);

			foreach (array_values(array_unique($song->getArtistIDs())) as $index => $artistID) {
				Database::execute("INSERT INTO releases_song (artistID, songID, artistIndex) VALUES (?, ?, ?)", [$artistID, $songID, $index]);
			}
			ArtistController::updateActiveSince($song->getArtistIDs(), $releaseDate);

			return $songID;
		});
	}

	public static function incrementPlaycount(int $songID): bool
	{
		return Database::execute("UPDATE song SET playcount = COALESCE(playcount, 0) + 1 WHERE songID = ?", [$songID]) > 0;
	}

	/**
	 * Deletes the song, removes it from albums and playlists (updating their length and duration)
	 * and deletes its lyrics, its audio and, if unused elsewhere, its image.
	 */
	public static function deleteSong(int $songID): void
	{
		Database::transaction(function () use ($songID) {
			$row = Database::fetchOne("SELECT audioID, imageID, lyricsID FROM song WHERE songID = ?", [$songID]);
			if ($row === null) return;

			$albumIDs = Database::fetchIDs("SELECT albumID FROM in_album WHERE songID = ?", [$songID]);
			$playlistIDs = Database::fetchIDs("SELECT playlistID FROM in_playlist WHERE songID = ?", [$songID]);

			Database::execute("DELETE FROM in_playlist WHERE songID = ?", [$songID]);
			Database::execute("DELETE FROM in_album WHERE songID = ?", [$songID]);
			Database::execute("DELETE FROM releases_song WHERE songID = ?", [$songID]);
			Database::execute("DELETE FROM song WHERE songID = ?", [$songID]);

			LyricsController::deleteText(self::nullableInt($row["lyricsID"]));
			AlbumController::recalculate($albumIDs);
			PlaylistController::recalculate($playlistIDs);
			AudioController::deleteAudio(self::nullableInt($row["audioID"]));
			ImageController::deleteIfUnused(self::nullableInt($row["imageID"]));
		});
	}

	/**
	 * Songs on which the given artist is the only credited artist.
	 * @return int[]
	 */
	public static function getSoleArtistSongIDs(int $artistID): array
	{
		return Database::fetchIDs("
			SELECT songID FROM releases_song
			WHERE artistID = ?
			AND songID NOT IN (SELECT songID FROM releases_song WHERE artistID <> ?)", [$artistID, $artistID]);
	}

	protected static function searchCondition(string $word): array
	{
		return [
			"song.title LIKE ? OR song.ISRC = ? OR song.songID = ? OR song.songID IN (
				SELECT releases_song.songID FROM releases_song
				JOIN artist ON artist.artistID = releases_song.artistID
				WHERE artist.name LIKE ?)",
			[self::like($word), $word, (int)$word, self::like($word)],
		];
	}
}
