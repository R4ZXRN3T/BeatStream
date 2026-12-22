<?php

includeController(ControllerType::DATABASE);
includeController(ControllerType::SONG_CONTROLLER);
includeController(ControllerType::ALBUM_CONTROLLER);
includeController(ControllerType::ARTIST_CONTROLLER);
includeController(ControllerType::PLAYLIST_CONTROLLER);

/**
 * Recommendations, built from two things:
 *
 *  - How songs sound: the analyzer (docker/analyzer) stores an embedding per audio (audio_embedding). Songs that sound
 *    alike have a small cosine distance (pgvector's <=>), whatever their genre tag says.
 *  - What the user listens to: plays (recent ones count more), Liked Music and own playlists, skips and
 *    "not interested" (see HistoryController).
 *
 * taste() combines both into a score per song (user_taste): how close the song sounds to what the user likes, plus a
 * bit for artists they like. Everything else ranks songs by that score, mixed with how long ago the user played them
 * (freshness()) and some randomness, so the results change from visit to visit.
 *
 * Without embeddings (analyzer not running yet) the taste only uses the artists, without any history every song
 * has the same neutral score, so the results are random.
 */
final class RecommendationController
{
	/** Taste score of songs that have none (not analyzed, no history yet). */
	private const float NEUTRAL_TASTE = 0.25;
	/** Width of the similarity kernel (cosine distance): songs this far from a seed song get 1/e of its weight. */
	private const float KERNEL_WIDTH = 0.1;
	/** Most important songs of the history that the taste is computed from. */
	private const int POSITIVE_SEEDS = 60;
	private const int NEGATIVE_SEEDS = 30;
	/** The taste is computed again after this long if there was new activity, and after a day in any case. */
	private const int TASTE_REFRESH_SECONDS = 600;
	private const int TASTE_MAX_AGE_SECONDS = 86400;
	/** Randomness of the rankings (Gumbel noise on the log score): 0 = always the same order. */
	private const float TEMPERATURE = 0.3;
	/** Songs of a style cluster needed for a style mix. */
	private const int MIN_MIX_SONGS = 8;
	private const int MIX_SIZE = 40;

	// ---------------------------------------------------------------------------------------------------------- taste
	/** Songs among the quick picks that the user hasn't heard yet (of artists they listen to right now). */
	private const int QUICK_PICKS_NEW = 2;
	/** The fixed mixes: key => [title, subtitle]. There is also one per style cluster, see styleMixKey(). */
	private const array MIXES = [
		"supermix" => ["My Supermix", "Everything you like, old and new"],
		"discover" => ["Discover Mix", "Songs you haven't heard yet"],
		"replay" => ["Replay Mix", "Your most played songs"],
	];

	/**
	 * Songs for the discover page: ones that fit the user's taste and that they never heard, or not for a long time
	 * or only rarely. $seed keeps the order the same across the pages of the list.
	 * @return Song[]
	 */
	public static function forYouSongs(string $userID, string $seed, ?int $limit, ?int $offset): array
	{
		self::taste($userID);
		$pool = self::pool($userID);
		$now = time();
		$scores = [];
		$groups = [];
		foreach ($pool as $id => $song) {
			$scores[$id] = $song["taste"] * self::freshness($song["playCount"], $song["lastPlayed"], $now);
			$groups[$id] = $song["artistID"];
		}
		return SongController::hydrate(self::page(self::rank($scores, $seed, self::TEMPERATURE, $groups), $limit, $offset));
	}

	/**
	 * Computes the user's taste (user_taste) if it is missing or outdated, see the class comment.
	 * Fast enough to run inside a request (a few hundred ms for 10,000 songs), and cached.
	 */
	public static function taste(string $userID): void
	{
		$now = time();
		$row = Database::fetchOne("SELECT tasteUpdatedAt FROM users WHERE userID = ?", [$userID]);
		if ($row === null || !self::tasteOutdated($userID, $row["tasteUpdatedAt"], $now)) return;

		Database::transaction(function () use ($userID, $now) {
			// Parallel requests wait for the first one instead of computing the same again
			Database::fetchOne("SELECT pg_advisory_xact_lock(hashtext(?))", ["beatstream-taste:$userID"]);
			$updatedAt = Database::fetchOne("SELECT tasteUpdatedAt FROM users WHERE userID = ?", [$userID])["tasteUpdatedAt"] ?? null;
			if (!self::tasteOutdated($userID, $updatedAt, $now)) return;

			$scores = self::computeTaste($userID, date('Y-m-d H:i:s', $now));
			Database::execute("DELETE FROM user_taste WHERE userID = ?", [$userID]);
			if ($scores !== []) {
				Database::execute(
					"INSERT INTO user_taste (userID, songID, score) SELECT ?, t.songID, t.score FROM unnest(?::text[], ?::real[]) AS t(songID, score)",
					[$userID, self::textArray(array_keys($scores)), self::realArray(array_values($scores))]
				);
			}
			Database::execute("UPDATE users SET tasteUpdatedAt = ? WHERE userID = ?", [date('Y-m-d H:i:s', $now), $userID]);
		});
	}

	// ---------------------------------------------------------------------------------------------------------- song pool

	private static function tasteOutdated(string $userID, ?string $updatedAt, int $now): bool
	{
		if ($updatedAt === null) return true;
		$age = $now - strtotime($updatedAt);
		if ($age >= self::TASTE_MAX_AGE_SECONDS) return true;
		if ($age < self::TASTE_REFRESH_SECONDS) return false;
		// Anything new since then? Deleting history and "not interested" reset tasteUpdatedAt themselves.
		return Database::fetchOne("
			SELECT 1 WHERE EXISTS (SELECT 1 FROM plays WHERE userID = ? AND playedDate > ?)
				OR EXISTS (SELECT 1 FROM skips WHERE userID = ? AND skippedAt > ?)
				OR EXISTS (SELECT 1 FROM in_playlist JOIN playlist ON playlist.playlistID = in_playlist.playlistID
					WHERE playlist.creatorID = ? AND in_playlist.addDate > ?)",
				[$userID, $updatedAt, $userID, $updatedAt, $userID, $updatedAt]) !== null;
	}

	/** @return array<string, float> songID => taste score 0..1, empty without any history */
	private static function computeTaste(string $userID, string $now): array
	{
		[$positive, $negative] = self::seeds($userID, $now);
		if ($positive === [] && $negative === []) return [];
		$seeds = $positive + $negative;

		// Similarity of every analyzed song to the seeds (a kernel density), and the user's weight of its artists
		$rows = Database::fetchAll("
			WITH seed AS (
				SELECT * FROM unnest(?::text[], ?::real[]) AS t(songID, weight)
			), seed_embedding AS (
				SELECT seed.weight, e.embedding FROM seed
				JOIN song ON song.songID = seed.songID
				JOIN audio_embedding e ON e.audioID = song.audioID AND e.embedding IS NOT NULL
			), similarity AS (
				SELECT song.songID,
					SUM(GREATEST(s.weight, 0) * EXP(-(e.embedding <=> s.embedding) / ?)) AS positive,
					SUM(GREATEST(-s.weight, 0) * EXP(-(e.embedding <=> s.embedding) / ?)) AS negative
				FROM song
				JOIN audio_embedding e ON e.audioID = song.audioID AND e.embedding IS NOT NULL
				CROSS JOIN seed_embedding s
				GROUP BY song.songID
			), artist_weight AS (
				SELECT releases_song.artistID, SUM(seed.weight) AS weight
				FROM seed JOIN releases_song ON releases_song.songID = seed.songID
				GROUP BY releases_song.artistID
			), artist AS (
				SELECT releases_song.songID, MAX(artist_weight.weight) AS weight
				FROM releases_song JOIN artist_weight ON artist_weight.artistID = releases_song.artistID
				GROUP BY releases_song.songID
			)
			SELECT song.songID, similarity.positive, similarity.negative, artist.weight AS artist
			FROM song
			LEFT JOIN similarity ON similarity.songID = song.songID
			LEFT JOIN artist ON artist.songID = song.songID",
			[self::textArray(array_keys($seeds)), self::realArray(array_values($seeds)), self::KERNEL_WIDTH, self::KERNEL_WIDTH]);

		$maxPositive = max(array_map(fn($row) => (float)$row["positive"], $rows) ?: [0]);
		$maxNegative = max(array_map(fn($row) => (float)$row["negative"], $rows) ?: [0]);
		$maxArtist = max(array_map(fn($row) => abs((float)$row["artist"]), $rows) ?: [0]);

		$scores = [];
		foreach ($rows as $row) {
			$artist = $maxArtist > 0 ? (float)$row["artist"] / $maxArtist : 0.0;
			if ($row["positive"] !== null && $maxPositive > 0) {
				// sqrt: a niche the user rarely listens to still gets songs, not only the heavy rotation
				$sound = sqrt((float)$row["positive"] / $maxPositive);
				$dislike = $maxNegative > 0 ? (float)$row["negative"] / $maxNegative : 0.0;
				$score = 0.8 * $sound + 0.2 * max($artist, 0) - 0.4 * $dislike - 0.2 * max(-$artist, 0);
			} else {
				// Not analyzed (or nothing in the history is): only the artists are known
				$score = 0.15 + 0.6 * max($artist, 0) - 0.15 * max(-$artist, 0);
			}
			$scores[(string)$row["songID"]] = round(min(1.0, max(0.0, $score)), 4);
		}
		return $scores;
	}

	/**
	 * The weight of every song in the user's history (positive: they like it, negative: they don't), the most
	 * important ones first.
	 * @return array{0: array<string, float>, 1: array<string, float>} positive and negative seeds, songID => weight
	 */
	private static function seeds(string $userID, string $now): array
	{
		// Ages in days. Plays fade over a month, but keep a little long-term weight. Liked songs count like a few
		// plays, songs in own playlists like one. Skips fade over a month.
		$age = fn(string $column) => "(EXTRACT(EPOCH FROM (?::timestamp - $column)) / 86400.0)";
		$rows = Database::fetchAll("
			SELECT songID, SUM(weight) AS weight FROM (
				SELECT songID, EXP(-{$age('playedDate')} / 30.0) + 0.25 * EXP(-{$age('playedDate')} / 365.0) AS weight
				FROM plays WHERE userID = ?
				UNION ALL
				SELECT in_playlist.songID, (CASE WHEN playlist.kind = ? THEN 3.0 ELSE 1.0 END) * (0.5 + 0.5 * EXP(-{$age('in_playlist.addDate')} / 180.0))
				FROM in_playlist JOIN playlist ON playlist.playlistID = in_playlist.playlistID
				WHERE playlist.creatorID = ?
				UNION ALL
				SELECT songID, -0.6 * EXP(-{$age('skippedAt')} / 30.0) FROM skips WHERE userID = ?
				UNION ALL
				SELECT songID, -5.0 FROM not_interested WHERE userID = ? AND songID IS NOT NULL
			) signals
			GROUP BY songID",
			[$now, $now, $userID, PlaylistController::KIND_LIKES, $now, $userID, $now, $userID, $userID]);

		$positive = [];
		$negative = [];
		foreach ($rows as $row) {
			$weight = (float)$row["weight"];
			// A song in heavy rotation must not drown out everything else
			if ($weight > 0.01) $positive[(string)$row["songID"]] = log(1 + $weight);
			elseif ($weight < -0.01) $negative[(string)$row["songID"]] = $weight;
		}
		arsort($positive);
		asort($negative);
		return [array_slice($positive, 0, self::POSITIVE_SEEDS, true), array_slice($negative, 0, self::NEGATIVE_SEEDS, true)];
	}

	// ---------------------------------------------------------------------------------------------------------- ranking

	/** PostgreSQL array literal of IDs (IDs only contain [0-9a-z], so nothing needs quoting). */
	private static function textArray(array $ids): string
	{
		return "{" . implode(",", array_map(fn($id) => preg_replace('/[^0-9a-z]/', '', (string)$id), $ids)) . "}";
	}

	/** @param float[] $values */
	private static function realArray(array $values): string
	{
		return "{" . implode(",", array_map(fn($value) => sprintf("%.6F", $value), $values)) . "}";
	}

	// ---------------------------------------------------------------------------------------------------------- discover ("For you")

	/**
	 * Every song that may be recommended to the user (has audio, not "not interested"), with what is needed to rank it.
	 * @return array<string, array{songID: string, taste: float, playCount: int, lastPlayed: ?int, recent: float, month: float, artistID: ?string, clusterID: ?int}>
	 *     lastPlayed: Unix time, recent: plays of the last weeks (each fading over a week), month: the same fading over
	 *     a month
	 */
	private static function pool(string $userID): array
	{
		$now = date('Y-m-d H:i:s');
		$rows = Database::fetchAll("
			SELECT song.songID, user_taste.score AS taste, plays.playCount, plays.lastPlayed, plays.recent, plays.month, e.clusterID,
				(SELECT artistID FROM releases_song WHERE releases_song.songID = song.songID ORDER BY artistIndex LIMIT 1) AS artistID
			FROM song
			LEFT JOIN user_taste ON user_taste.userID = ? AND user_taste.songID = song.songID
			LEFT JOIN (
				SELECT songID, COUNT(*) AS playCount, MAX(playedDate) AS lastPlayed,
					SUM(EXP(-EXTRACT(EPOCH FROM (?::timestamp - playedDate)) / 86400.0 / 7.0)) AS recent,
					SUM(EXP(-EXTRACT(EPOCH FROM (?::timestamp - playedDate)) / 86400.0 / 30.0)) AS month
				FROM plays WHERE userID = ? GROUP BY songID
			) plays ON plays.songID = song.songID
			LEFT JOIN audio_embedding e ON e.audioID = song.audioID
			WHERE song.audioID IS NOT NULL AND " . self::notExcluded('song.songID'),
			[$userID, $now, $now, $userID, $userID, $userID]);

		$pool = [];
		foreach ($rows as $row) {
			$id = (string)$row["songID"];
			$pool[$id] = [
				"songID" => $id,
				"taste" => $row["taste"] === null ? self::NEUTRAL_TASTE : max(0.01, (float)$row["taste"]),
				"playCount" => (int)$row["playCount"],
				"lastPlayed" => $row["lastPlayed"] === null ? null : strtotime($row["lastPlayed"]),
				"recent" => (float)$row["recent"],
				"month" => (float)$row["month"],
				"artistID" => $row["artistID"] === null ? null : (string)$row["artistID"],
				"clusterID" => $row["clusterID"] === null ? null : (int)$row["clusterID"],
			];
		}
		return $pool;
	}

	/** SQL condition: the song is not "not interested", directly or through one of its artists. Takes the userID twice. */
	private static function notExcluded(string $songColumn): string
	{
		return "$songColumn NOT IN (SELECT songID FROM not_interested WHERE userID = ? AND songID IS NOT NULL)
			AND $songColumn NOT IN (SELECT releases_song.songID FROM releases_song
				JOIN not_interested ON not_interested.artistID = releases_song.artistID AND not_interested.userID = ?)";
	}

	/**
	 * 0..1: how much the user would like to hear the song again. Never played songs are 1, played ones start near 0
	 * and recover over a month or two (longer the more often they were played).
	 */
	private static function freshness(int $playCount, ?int $lastPlayed, int $now): float
	{
		if ($playCount === 0 || $lastPlayed === null) return 1.0;
		$days = max(0, $now - $lastPlayed) / 86400;
		$recovery = 30 * (1 + log(1 + $playCount));
		return max(0.02, 1 - exp(-$days / $recovery));
	}

	/** @param string[] $ids */
	private static function page(array $ids, ?int $limit, ?int $offset): array
	{
		if ($limit === null) return $ids;
		return array_slice($ids, max(0, $offset ?? 0), max(0, $limit));
	}

	/**
	 * Orders items by score with some randomness (Gumbel-max sampling on log(score)). With the same $seed the order is
	 * always the same, so pages of a list fit together.
	 * @param array<string, float> $scores id => score > 0
	 * @param ?array<string, ?string> $groups id => group (e.g. the artist): later items of a group are moved back a bit,
	 *     so one artist doesn't fill the top of the list
	 * @return string[] ids, best first
	 */
	private static function rank(array $scores, string $seed, float $temperature = self::TEMPERATURE, ?array $groups = null): array
	{
		$keys = [];
		foreach ($scores as $id => $score) {
			$u = (crc32("$seed:$id") + 0.5) / 4294967296;
			$keys[$id] = log(max($score, 1e-6)) + $temperature * -log(-log($u));
		}
		arsort($keys);
		if ($groups !== null) {
			$seen = [];
			foreach ($keys as $id => $key) {
				$group = $groups[$id] ?? null;
				if ($group === null) continue;
				$keys[$id] = $key + log(0.8) * ($seen[$group] ?? 0);
				$seen[$group] = ($seen[$group] ?? 0) + 1;
			}
			arsort($keys);
		}
		return array_map('strval', array_keys($keys));
	}

	/**
	 * @param bool $includeSingles false: only albums (the home page, like the random albums without recommendations)
	 * @return Album[] albums whose songs fit the user's taste and that they didn't play recently
	 */
	public static function forYouAlbums(string $userID, string $seed, ?int $limit, ?int $offset, bool $includeSingles = true): array
	{
		$rows = Database::fetchAll("
			SELECT in_album.albumID AS groupID, in_album.songID FROM in_album
			JOIN album ON album.albumID = in_album.albumID" . ($includeSingles ? "" : "
			WHERE album.isSingle = FALSE"));
		$ids = self::rankGroups($userID, $seed, $rows, self::artistGroups("releases_album", "albumID"));
		return AlbumController::hydrate(self::page($ids, $limit, $offset));
	}

	/**
	 * Ranks albums/artists/playlists by their songs: the taste of the best fitting songs and the average, times how
	 * fresh the group is for the user. Groups without any recommendable song are left out.
	 * @param array<array{groupID: string, songID: string}> $rows
	 * @param ?array<string, ?string> $groups id => main artist, see rank()
	 * @return string[]
	 */
	private static function rankGroups(string $userID, string $seed, array $rows, ?array $groups = null): array
	{
		self::taste($userID);
		$pool = self::pool($userID);
		$now = time();

		$songs = [];
		foreach ($rows as $row) $songs[(string)$row["groupID"]][] = (string)$row["songID"];

		$scores = [];
		foreach ($songs as $id => $songIDs) {
			$tastes = [];
			$plays = 0;
			$lastPlayed = null;
			foreach ($songIDs as $songID) {
				if (!isset($pool[$songID])) continue;
				$tastes[] = $pool[$songID]["taste"];
				$plays += $pool[$songID]["playCount"];
				if ($pool[$songID]["lastPlayed"] !== null) $lastPlayed = max($lastPlayed ?? 0, $pool[$songID]["lastPlayed"]);
			}
			if ($tastes === []) continue;
			rsort($tastes);
			$best = array_slice($tastes, 0, 3);
			$taste = 0.6 * (array_sum($best) / count($best)) + 0.4 * (array_sum($tastes) / count($tastes));
			// Plays per song, so a long album isn't treated as heavily played after one listen of a single song
			$scores[(string)$id] = $taste * self::freshness((int)ceil($plays / count($songIDs)), $lastPlayed, $now);
		}
		return self::rank($scores, $seed, self::TEMPERATURE, $groups);
	}

	// ---------------------------------------------------------------------------------------------------------- quick picks

	/** @return array<string, string> albumID => main artistID, for rank() */
	private static function artistGroups(string $table, string $column): array
	{
		$groups = [];
		foreach (Database::fetchAll("SELECT $column AS id, artistID FROM $table WHERE artistIndex = 0") as $row) {
			$groups[(string)$row["id"]] = (string)$row["artistID"];
		}
		return $groups;
	}

	/** @return Artist[] */
	public static function forYouArtists(string $userID, string $seed, ?int $limit, ?int $offset): array
	{
		$rows = Database::fetchAll("SELECT artistID AS groupID, songID FROM releases_song");
		$excluded = Database::fetchIDs("SELECT artistID FROM not_interested WHERE userID = ? AND artistID IS NOT NULL", [$userID]);
		$ids = array_values(array_diff(self::rankGroups($userID, $seed, $rows), $excluded));
		return ArtistController::hydrate(self::page($ids, $limit, $offset));
	}

	// ---------------------------------------------------------------------------------------------------------- mixes

	/** @return Playlist[] the playlists the user can see, except Liked Music */
	public static function forYouPlaylists(string $userID, string $seed, ?int $limit, ?int $offset): array
	{
		$rows = Database::fetchAll("
			SELECT in_playlist.playlistID AS groupID, in_playlist.songID FROM in_playlist
			JOIN playlist ON playlist.playlistID = in_playlist.playlistID
			WHERE playlist.kind <> ? AND (playlist.isPublic = TRUE OR playlist.creatorID = ?)",
			[PlaylistController::KIND_LIKES, $userID]);
		return PlaylistController::hydrate(self::page(self::rankGroups($userID, $seed, $rows), $limit, $offset));
	}

	/**
	 * The songs of the home page, like YouTube Music's quick picks: what the user listens to right now. Mostly songs
	 * they played recently, or older ones of the artists they currently listen to, plus QUICK_PICKS_NEW songs of those
	 * artists that they haven't heard yet. The song that just played is left out for a while. Without enough history,
	 * songs that fit their taste fill up. At most 6 songs per artist (if possible, current interest is often a few
	 * artists), mixed so no artist comes twice in a row. Different on every call.
	 * @return Song[]
	 */
	public static function quickPicks(string $userID, int $limit): array
	{
		self::taste($userID);
		$pool = self::pool($userID);
		$now = time();
		$seed = randomHex(8);

		// How much the user listens to each artist right now, 0..1
		$artistPlays = [];
		foreach ($pool as $song) {
			if ($song["artistID"] === null) continue;
			$artistPlays[$song["artistID"]] = ($artistPlays[$song["artistID"]] ?? 0) + $song["recent"] + 0.3 * $song["month"];
		}
		$maxArtistPlays = $artistPlays === [] ? 0 : max($artistPlays);
		$artistInterest = fn(array $song) => $maxArtistPlays > 0 ? ($artistPlays[$song["artistID"]] ?? 0) / $maxArtistPlays : 0.0;

		$known = [];
		$new = [];
		$fitting = [];
		foreach ($pool as $id => $song) {
			if ($song["playCount"] > 0) {
				// Played lately, or by an artist in rotation. The song that just played rather not again.
				$hours = ($now - $song["lastPlayed"]) / 3600;
				$known[$id] = ($song["recent"] + 0.3 * $song["month"] + 0.15 * $artistInterest($song) + 0.01)
					* (0.6 + 0.4 * $song["taste"]) * (1 - 0.8 * exp(-$hours / 1.5));
			} else {
				if ($artistInterest($song) > 0) $new[$id] = $song["taste"] * $artistInterest($song);
				$fitting[$id] = $song["taste"];
			}
		}

		$picked = self::pick(self::rank($known, $seed), $pool, $limit - self::QUICK_PICKS_NEW, 6);
		// The new songs, then (little history) songs that fit the taste fill up
		foreach ([$new, $fitting] as $scores) {
			$candidates = array_values(array_diff(self::rank($scores, "$seed-new"), $picked));
			$picked = [...$picked, ...self::pick($candidates, $pool, $limit - count($picked), 2)];
		}
		// Mixed, not first the known and then the new songs
		$shuffled = self::rank(array_fill_keys($picked, 1.0), "$seed-order");
		return SongController::hydrate(self::pick($shuffled, $pool, $limit, PHP_INT_MAX));
	}

	/**
	 * The first $count of the ranked songs, preferably with at most $perArtist songs of each (main) artist. In a small
	 * library there may not be enough artists for that, then the best of the remaining songs fill up the list.
	 * Afterwards the songs are spread, so no artist comes twice in a row where that can be avoided.
	 * @param string[] $ranked
	 * @param ?string $previousArtist artist of the song played before the list (radio)
	 * @return string[]
	 */
	private static function pick(array $ranked, array $pool, int $count, int $perArtist, ?string $previousArtist = null): array
	{
		$picked = [];
		$skipped = [];
		$artists = [];
		foreach ($ranked as $id) {
			if (count($picked) >= $count) break;
			$artist = $pool[$id]["artistID"] ?? null;
			if ($artist !== null && ($artists[$artist] ?? 0) >= $perArtist) {
				$skipped[] = $id;
				continue;
			}
			$picked[] = $id;
			if ($artist !== null) $artists[$artist] = ($artists[$artist] ?? 0) + 1;
		}
		if (count($picked) < $count) $picked = array_merge($picked, array_slice($skipped, 0, $count - count($picked)));

		// Greedy: the best remaining song whose artist differs from the one before (looking a few songs ahead)
		$spread = [];
		$previous = $previousArtist;
		while ($picked !== []) {
			$index = 0;
			foreach (array_slice($picked, 0, 6) as $i => $id) {
				$artist = $pool[$id]["artistID"] ?? null;
				if ($artist === null || $artist !== $previous) {
					$index = $i;
					break;
				}
			}
			$id = array_splice($picked, $index, 1)[0];
			$spread[] = $id;
			$previous = $pool[$id]["artistID"] ?? null;
		}
		return $spread;
	}

	/**
	 * The mixes of the home page (without their songs, see mix()): the fixed ones and one per sound (style cluster)
	 * the user listens to, each with up to 4 covers of its best songs.
	 * @return list<array{key: string, title: string, subtitle: string, imageIDs: list<?string>}>
	 */
	public static function mixes(string $userID): array
	{
		self::taste($userID);
		$pool = self::pool($userID);

		// Style clusters, the ones the user listens to most first (without history: the biggest ones)
		$clusters = Database::fetchAll("SELECT clusterID, name FROM style_cluster WHERE size >= ? ORDER BY size DESC", [self::MIN_MIX_SONGS]);
		$affinity = self::clusterAffinity($pool);
		usort($clusters, fn($a, $b) => ($affinity[(int)$b["clusterID"]] ?? 0) <=> ($affinity[(int)$a["clusterID"]] ?? 0));
		$candidates = self::MIXES;
		foreach (array_slice($clusters, 0, 6) as $cluster) $candidates[self::styleMixKey((int)$cluster["clusterID"], $cluster["name"])] = [$cluster["name"] . " Mix", null];

		$now = time();
		$mixes = [];
		$usedImages = [];
		foreach ($candidates as $key => [$title, $subtitle]) {
			$scores = self::mixScores($key, $pool, $now);
			if (count($scores) < self::MIN_MIX_SONGS) continue;
			$mixes[] = [
				"key" => $key, "title" => $title, "subtitle" => $subtitle ?? count($scores) . " songs that sound alike",
				"imageIDs" => self::previewImages($scores, $usedImages),
			];
		}
		return $mixes;
	}

	/**
	 * How much the user listens to each style cluster (recent plays count most). Songs without cluster are -1.
	 * @return array<int, float> clusterID => affinity > 0
	 */
	private static function clusterAffinity(array $pool): array
	{
		$affinity = [];
		foreach ($pool as $song) {
			$cluster = $song["clusterID"] ?? -1;
			$affinity[$cluster] = ($affinity[$cluster] ?? 0) + $song["recent"] + 0.1 * $song["playCount"] + 0.01 * $song["taste"];
		}
		return $affinity;
	}

	/**
	 * Key of the mix of a style cluster: "style-<clusterID>-<hash of the name>". The analyzer rebuilds the clusters
	 * after uploads and reuses their IDs, so a key of an older home page then doesn't load another sound's songs.
	 */
	private static function styleMixKey(int $clusterID, string $name): string
	{
		return "style-$clusterID-" . hash('crc32b', $name);
	}

	/**
	 * The songs of a mix with their score (only the songs that belong in it).
	 * @param string $key a key of MIXES or of a style mix, see styleMixKey()
	 * @return array<string, float>
	 */
	private static function mixScores(string $key, array $pool, int $now): array
	{
		$clusterID = preg_match('/^style-(\d+)-/', $key, $match) ? (int)$match[1] : null;
		$scores = [];
		foreach ($pool as $id => $song) {
			$freshness = self::freshness($song["playCount"], $song["lastPlayed"], $now);
			$score = match ($key) {
				"supermix" => $song["taste"] * (0.4 + 0.6 * $freshness),
				"discover" => $song["playCount"] === 0 ? $song["taste"] : null,
				"replay" => $song["playCount"] > 0 ? $song["playCount"] + 3 * $song["recent"] : null,
				default => $song["clusterID"] === $clusterID ? $song["taste"] * (0.5 + 0.5 * $freshness) : null,
			};
			if ($score !== null) $scores[$id] = $score;
		}
		return $scores;
	}

	/**
	 * Up to 4 covers of the best scored songs: different ones (songs of an album often share one), and preferably ones
	 * that the mixes before don't show.
	 * @param array<string, float> $scores
	 * @param array<string, true> $usedImages covers of the previous mixes, the new ones are added
	 * @return list<string>
	 */
	private static function previewImages(array $scores, array &$usedImages): array
	{
		arsort($scores);
		$songs = SongController::hydrate(array_slice(array_map('strval', array_keys($scores)), 0, 40));
		$images = [];
		foreach ([false, true] as $allowUsed) {
			foreach ($songs as $song) {
				$image = $song->getImageID();
				if ($image === null || in_array($image, $images, true) || (!$allowUsed && isset($usedImages[$image]))) continue;
				$images[] = $image;
				if (count($images) >= 4) break 2;
			}
		}
		foreach ($images as $image) $usedImages[$image] = true;
		return $images;
	}

	/**
	 * The songs of a mix (see mixes()), in an order where each song sounds a bit like the one before. Different on
	 * every call. Null if the mix doesn't exist (anymore, the style clusters are rebuilt after uploads).
	 * @return ?array{key: string, title: string, songs: Song[]}
	 */
	public static function mix(string $userID, string $key): ?array
	{
		if (isset(self::MIXES[$key])) {
			$title = self::MIXES[$key][0];
		} elseif (preg_match('/^style-(\d+)-[0-9a-f]{8}$/', $key, $match)) {
			$name = Database::fetchOne("SELECT name FROM style_cluster WHERE clusterID = ?", [(int)$match[1]])["name"] ?? null;
			// The cluster IDs are reused when the clusters are rebuilt, the name tells whether it still is the same sound
			if ($name === null || self::styleMixKey((int)$match[1], $name) !== $key) return null;
			$title = "$name Mix";
		} else {
			return null;
		}

		self::taste($userID);
		$pool = self::pool($userID);
		$songIDs = self::pick(self::rank(self::mixScores($key, $pool, time()), randomHex(8)), $pool, self::MIX_SIZE, 3);
		return ["key" => $key, "title" => $title, "songs" => SongController::hydrate(self::flowOrder($songIDs))];
	}

	// ---------------------------------------------------------------------------------------------------------- radio

	/**
	 * Orders songs so each one sounds like the one before (greedy nearest neighbor, starting with the first song).
	 * Songs without embedding keep their place at the end.
	 * @param string[] $songIDs
	 * @return string[]
	 */
	private static function flowOrder(array $songIDs): array
	{
		if (count($songIDs) < 3) return $songIDs;
		$distance = self::distances($songIDs);
		$remaining = array_values(array_filter($songIDs, fn($id) => isset($distance[$id])));
		$rest = array_values(array_filter($songIDs, fn($id) => !isset($distance[$id])));
		if ($remaining === []) return $songIDs;

		$order = [array_shift($remaining)];
		while ($remaining !== []) {
			$current = end($order);
			usort($remaining, fn($a, $b) => $distance[$current][$a] <=> $distance[$current][$b]);
			// One of the three closest, so a mix isn't the same every time
			$next = array_splice($remaining, random_int(0, min(2, count($remaining) - 1)), 1)[0];
			$order[] = $next;
		}
		return array_merge($order, $rest);
	}

	/**
	 * Cosine distances between the songs (only those with an embedding).
	 * @param string[] $songIDs
	 * @return array<string, array<string, float>> songID => songID => distance
	 */
	private static function distances(array $songIDs): array
	{
		if ($songIDs === []) return [];
		$rows = Database::fetchAll("
			WITH s AS (
				SELECT song.songID, e.embedding FROM song
				JOIN audio_embedding e ON e.audioID = song.audioID AND e.embedding IS NOT NULL
				WHERE song.songID IN (" . Database::placeholders(count($songIDs)) . ")
			)
			SELECT a.songID AS source, b.songID AS target, a.embedding <=> b.embedding AS distance
			FROM s a JOIN s b ON a.songID <> b.songID", array_values($songIDs));
		$distance = [];
		foreach ($rows as $row) $distance[(string)$row["source"]][(string)$row["target"]] = (float)$row["distance"];
		return $distance;
	}

	// ---------------------------------------------------------------------------------------------------------- status

	/**
	 * Songs that continue from the given ones (autoplay when the queue ends, "Start radio"): they sound like the
	 * seed songs (the last ones count most), fit the user's taste and are spread over different artists.
	 * Falls back to songs of the same artists and the user's taste if the seeds aren't analyzed yet.
	 * @param string[] $seedIDs oldest first
	 * @param string[] $excludeIDs e.g. the songs already in the queue
	 * @return Song[]
	 */
	public static function radio(string $userID, array $seedIDs, array $excludeIDs, int $limit): array
	{
		self::taste($userID);
		$pool = self::pool($userID);
		$now = time();
		$seed = randomHex(8);
		$exclude = array_flip([...$excludeIDs, ...$seedIDs]);

		$scores = [];
		$target = self::seedEmbedding($seedIDs);
		if ($target !== null) {
			$rows = Database::fetchAll("
				SELECT song.songID, 1 - (e.embedding <=> ?::halfvec) AS similarity FROM song
				JOIN audio_embedding e ON e.audioID = song.audioID AND e.embedding IS NOT NULL
				ORDER BY e.embedding <=> ?::halfvec
				LIMIT ?", [$target, $target, 300 + count($exclude)]);
			foreach ($rows as $row) {
				$id = (string)$row["songID"];
				if (isset($exclude[$id]) || !isset($pool[$id])) continue;
				$song = $pool[$id];
				$similarity = max(0.01, (float)$row["similarity"]);
				// Mostly how close it sounds, then the taste. Songs heard in the last hours only rarely.
				$hours = $song["lastPlayed"] === null ? 1000 : ($now - $song["lastPlayed"]) / 3600;
				$scores[$id] = $similarity ** 8 * (0.5 + 0.5 * $song["taste"]) * (1 - 0.9 * exp(-$hours / 6));
			}
		}

		if (count($scores) < $limit) {
			// Not analyzed: songs of the seed artists first, then by taste
			$seedArtists = $seedIDs === [] ? [] : array_flip(Database::fetchIDs(
				"SELECT DISTINCT artistID FROM releases_song WHERE songID IN (" . Database::placeholders(count($seedIDs)) . ")", $seedIDs));
			foreach ($pool as $id => $song) {
				if (isset($exclude[$id]) || isset($scores[$id])) continue;
				$sameArtist = $song["artistID"] !== null && isset($seedArtists[$song["artistID"]]);
				$scores[$id] = 0.001 * $song["taste"] * ($sameArtist ? 10 : 1) * self::freshness($song["playCount"], $song["lastPlayed"], $now);
			}
		}

		// Each further song of an artist ranks a bit lower (other artists that sound as close come first), at most 5
		// per artist if possible, and not the same artist twice in a row
		$previous = $seedIDs === [] ? null : ($pool[end($seedIDs)]["artistID"] ?? null);
		$groups = array_map(fn($song) => $song["artistID"], $pool);
		return SongController::hydrate(self::pick(self::rank($scores, $seed, 0.4, $groups), $pool, $limit, 5, $previous));
	}

	/** Weighted average of the seeds' embeddings (the last seed counts most), as a pgvector string. */
	private static function seedEmbedding(array $seedIDs): ?string
	{
		if ($seedIDs === []) return null;
		$rows = Database::fetchAll("
			SELECT song.songID, e.embedding::text AS embedding FROM song
			JOIN audio_embedding e ON e.audioID = song.audioID AND e.embedding IS NOT NULL
			WHERE song.songID IN (" . Database::placeholders(count($seedIDs)) . ")", $seedIDs);
		$embeddings = [];
		foreach ($rows as $row) $embeddings[(string)$row["songID"]] = json_decode($row["embedding"], true);

		$sum = null;
		foreach (array_values($seedIDs) as $index => $id) {
			if (!isset($embeddings[$id])) continue;
			$weight = 1 + $index;
			foreach ($embeddings[$id] as $i => $value) $sum[$i] = ($sum[$i] ?? 0) + $weight * $value;
		}
		if ($sum === null) return null;
		$norm = sqrt(array_sum(array_map(fn($value) => $value * $value, $sum))) ?: 1;
		return "[" . implode(",", array_map(fn($value) => round($value / $norm, 6), $sum)) . "]";
	}

	// ---------------------------------------------------------------------------------------------------------- helpers

	/**
	 * Progress of the analyzer, for the settings page.
	 * @return array{songs: int, analyzed: int, pending: int, failed: int, clusters: int, lastAnalyzedAt: ?string}
	 */
	public static function status(): array
	{
		$row = Database::fetchOne("
			SELECT
				COUNT(*) AS songs,
				COUNT(*) FILTER (WHERE e.embedding IS NOT NULL) AS analyzed,
				COUNT(*) FILTER (WHERE e.audioID IS NULL) AS pending,
				COUNT(*) FILTER (WHERE e.error IS NOT NULL) AS failed,
				(SELECT COUNT(*) FROM style_cluster) AS clusters,
				MAX(e.analyzedAt) AS lastAnalyzedAt
			FROM song
			JOIN audio ON audio.audioID = song.audioID
			LEFT JOIN audio_embedding e ON e.audioID = audio.audioID");
		return [
			"songs" => (int)$row["songs"],
			"analyzed" => (int)$row["analyzed"],
			"pending" => (int)$row["pending"],
			"failed" => (int)$row["failed"],
			"clusters" => (int)$row["clusters"],
			"lastAnalyzedAt" => $row["lastAnalyzedAt"],
		];
	}

	/** Whether the user wants recommendations (Settings -> Recommendations). */
	public static function enabledFor(string $userID): bool
	{
		return (bool)(Database::fetchOne("SELECT recommendationsEnabled FROM users WHERE userID = ?", [$userID])["recommendationsEnabled"] ?? false);
	}
}
