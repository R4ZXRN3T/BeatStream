<?php

includeController(ControllerType::BASE_CONTROLLER);
includeController(ControllerType::ARTIST_CONTROLLER);
includeController(ControllerType::ALBUM_CONTROLLER);
includeController(ControllerType::PLAYLIST_CONTROLLER);
includeController(ControllerType::AUDIO_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeController(ControllerType::LYRICS_CONTROLLER);
includeController(ControllerType::PLAY_CONTROLLER);
includeObject(ObjectType::SONG);

/** @extends BaseController<Song> */
class SongController extends BaseController
{
	protected const string TABLE = "song";
	protected const string ID = "songID";
	public const string DEFAULT_SORT = "title";
	public const array SORT_COLUMNS = [
		"songid" => "song.songID",
		"title" => "song.title",
		"artistname" => "sort_artist.name",
		"genre" => "song.genre",
		"releasedate" => "song.releaseDate",
		"length" => "song.songLength",
		"playcount" => PlayController::SONG_PLAYCOUNT_SQL,
		"isrc" => "song.ISRC",
	];
	protected const string SORT_JOINS = "
		LEFT JOIN releases_song sort_rs ON sort_rs.songID = song.songID AND sort_rs.artistIndex = 0
		LEFT JOIN artist sort_artist ON sort_artist.artistID = sort_rs.artistID";

	public static function getSongByID(string $songID): ?Song
	{
		return self::getByID($songID);
	}

	/** @return Song[] in track order */
	public static function getAlbumSongs(string $albumID): array
	{
		return self::hydrate(Database::fetchIDs("SELECT songID FROM in_album WHERE albumID = ? ORDER BY songIndex", [$albumID]));
	}

	/** @return Song[] */
	public static function hydrate(array $ids): array
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return [];
		$placeholders = Database::placeholders(count($ids));

		$rows = self::indexBy(Database::fetchAll("
			SELECT song.*, audio.bitDepth, audio.sampleRate
			FROM song
			LEFT JOIN audio ON audio.audioID = song.audioID
			WHERE song.songID IN ($placeholders)", $ids), "songID");
		$artists = self::groupBy(Database::fetchAll("
			SELECT releases_song.songID, artist.artistID, artist.name
			FROM releases_song
			JOIN artist ON artist.artistID = releases_song.artistID
			WHERE releases_song.songID IN ($placeholders)
			ORDER BY releases_song.artistIndex", $ids), "songID");
		$playcounts = PlayController::countSongPlays($ids);

		$songs = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$songArtists = $artists[$id] ?? [];

			$songs[] = new Song(
				(string)$row["songID"],
				$row["title"],
				array_column($songArtists, "name"),
				array_map('strval', array_column($songArtists, "artistID")),
				$row["genre"],
				$row["releaseDate"],
				(int)$row["songLength"],
				self::nullableID($row["audioID"]),
				self::nullableID($row["imageID"]),
				$row["ISRC"],
				self::nullableID($row["lyricsID"]),
				$playcounts[$id] ?? 0,
				$row["bitDepth"] === null ? null : (int)$row["bitDepth"],
				$row["sampleRate"] === null ? null : (int)$row["sampleRate"]
			);
		}
		return $songs;
	}

	/** @return Song[] every song the artist is credited on */
	public static function getArtistSongs(string $artistID, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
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
	 * @return string the new songID
	 */
	public static function insertSong(Song $song, ?string $lyrics = null): string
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
				"INSERT INTO song (songID, title, genre, releaseDate, songLength, audioID, imageID, ISRC, lyricsID)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
				[
					$songID, $song->getTitle(), $song->getGenre(), $releaseDate, $song->getSongLength(),
					$song->getAudioID(), $song->getImageID(), $song->getIsrc(), $lyricsID
				]
			);

			self::insertArtists($songID, $song->getArtistIDs());
			ArtistController::updateActiveSince($song->getArtistIDs(), $releaseDate);
			if ($song->getAudioID() !== null) AudioController::notifyAnalyzer();

			return $songID;
		});
	}

	/**
	 * Gives the song new audio (e.g. the same recording in a higher quality, see AudioController::findDuplicates())
	 * and deletes the old one. Everything else stays: plays, likes, playlists, albums (their durations are updated).
	 * @param int $durationMs length of the new audio
	 * @throws InvalidArgumentException if the song or the audio doesn't exist
	 */
	public static function replaceAudio(string $songID, string $audioID, int $durationMs): void
	{
		self::assertIDsExist("song", "songID", [$songID], "song");
		self::assertIDsExist("audio", "audioID", [$audioID], "audio");

		Database::transaction(function () use ($songID, $audioID, $durationMs) {
			$oldAudioID = self::nullableID(Database::fetchOne("SELECT audioID FROM song WHERE songID = ?", [$songID])["audioID"]);
			Database::execute("UPDATE song SET audioID = ?, songLength = ? WHERE songID = ?", [$audioID, $durationMs, $songID]);
			if ($oldAudioID !== $audioID) AudioController::deleteAudio($oldAudioID);

			AlbumController::recalculate(Database::fetchIDs("SELECT albumID FROM in_album WHERE songID = ?", [$songID]));
			PlaylistController::recalculate(Database::fetchIDs("SELECT playlistID FROM in_playlist WHERE songID = ?", [$songID]));
			AudioController::notifyAnalyzer();
		});
	}

	/** @param string[] $artistIDs credited in this order, duplicates are skipped */
	private static function insertArtists(string $songID, array $artistIDs): void
	{
		foreach (array_values(array_unique($artistIDs)) as $index => $artistID) {
			Database::execute("INSERT INTO releases_song (artistID, songID, artistIndex) VALUES (?, ?, ?)", [$artistID, $songID, $index]);
		}
	}

	/**
	 * Updates title, genre, release date, ISRC, image and lyrics and replaces the artist credits (in the given order).
	 * The audio (and with it the length) is changed by replaceAudio(). The song's lyricsID is ignored, the lyrics are set to $lyrics
	 * (null removes them). The previous image is deleted if nothing references it anymore.
	 */
	public static function updateSong(Song $song, ?string $lyrics): void
	{
		$songID = $song->getSongID();
		self::assertIDsExist("song", "songID", [$songID], "song");
		if ($song->getArtistIDs() === []) throw new InvalidArgumentException("A song needs at least one artist");
		self::assertIDsExist("artist", "artistID", $song->getArtistIDs(), "artist");
		if ($song->getImageID() !== null) self::assertIDsExist("image", "imageID", [$song->getImageID()], "image");

		Database::transaction(function () use ($song, $songID, $lyrics) {
			$current = Database::fetchOne("SELECT imageID, lyricsID FROM song WHERE songID = ?", [$songID]);
			$oldImageID = self::nullableID($current["imageID"]);
			$oldLyricsID = self::nullableID($current["lyricsID"]);
			$lyricsID = LyricsController::updateText($oldLyricsID, $lyrics);
			$releaseDate = $song->getReleaseDate()?->format("Y-m-d");

			Database::execute(
				"UPDATE song SET title = ?, genre = ?, releaseDate = ?, imageID = ?, ISRC = ?, lyricsID = ? WHERE songID = ?",
				[$song->getTitle(), $song->getGenre(), $releaseDate, $song->getImageID(), $song->getIsrc(), $lyricsID, $songID]
			);
			Database::execute("DELETE FROM releases_song WHERE songID = ?", [$songID]);
			self::insertArtists($songID, $song->getArtistIDs());
			ArtistController::updateActiveSince($song->getArtistIDs(), $releaseDate);

			if ($lyricsID === null) LyricsController::deleteText($oldLyricsID);
			if ($oldImageID !== $song->getImageID()) ImageController::deleteIfUnused($oldImageID);
		});
	}

	/**
	 * Deletes the song with its plays, removes it from albums and playlists (updating their length and duration)
	 * and deletes its lyrics, its audio and, if unused elsewhere, its image.
	 */
	public static function deleteSong(string $songID): void
	{
		Database::transaction(function () use ($songID) {
			$row = Database::fetchOne("SELECT audioID, imageID, lyricsID FROM song WHERE songID = ?", [$songID]);
			if ($row === null) return;

			$albumIDs = Database::fetchIDs("SELECT albumID FROM in_album WHERE songID = ?", [$songID]);
			$playlistIDs = Database::fetchIDs("SELECT playlistID FROM in_playlist WHERE songID = ?", [$songID]);

			PlayController::deleteSongPlays($songID);
			Database::execute("DELETE FROM in_playlist WHERE songID = ?", [$songID]);
			Database::execute("DELETE FROM in_album WHERE songID = ?", [$songID]);
			Database::execute("DELETE FROM releases_song WHERE songID = ?", [$songID]);
			Database::execute("DELETE FROM song WHERE songID = ?", [$songID]);

			LyricsController::deleteText(self::nullableID($row["lyricsID"]));
			AlbumController::recalculate($albumIDs);
			PlaylistController::recalculate($playlistIDs);
			AudioController::deleteAudio(self::nullableID($row["audioID"]));
			ImageController::deleteIfUnused(self::nullableID($row["imageID"]));
		});
	}

	/**
	 * Songs on which the given artist is the only credited artist.
	 * @return string[]
	 */
	public static function getSoleArtistSongIDs(string $artistID): array
	{
		return Database::fetchIDs("
			SELECT songID FROM releases_song
			WHERE artistID = ?
			AND songID NOT IN (SELECT songID FROM releases_song WHERE artistID <> ?)", [$artistID, $artistID]);
	}

	protected static function searchCondition(string $word): array
	{
		return [
			"LOWER(song.title) LIKE LOWER(?) OR LOWER(song.ISRC) = LOWER(?) OR song.songID = LOWER(?) OR song.songID IN (
				SELECT releases_song.songID FROM releases_song
				JOIN artist ON artist.artistID = releases_song.artistID
				WHERE LOWER(artist.name) LIKE LOWER(?))",
			[self::like($word), $word, $word, self::like($word)],
		];
	}
}
