<?php

use Random\RandomException;

includeController(ControllerType::DATABASE);
includeController(ControllerType::HTTP_CLIENT);
includeController(ControllerType::LISTENBRAINZ);
includeController(ControllerType::LAST_FM);

/**
 * Scrobbling services users can connect (user_integration): ListenBrainz (also self-hosted) and Last.fm.
 *
 * - Starting a listen (POST /songs/{id}/listen) sends "now playing" to them (sendNowPlaying()).
 * - A completed listen (PlayController::completeListen()) puts the play into scrobble_queue for every enabled
 *   integration (enqueue()), processQueue() submits it. The endpoints run both after the response was sent
 *   (afterResponse()), so the player never waits for a slow service. Failed submissions are retried with a growing
 *   delay by the next processQueue() of the same user and by cleanupJob.php.
 *
 * Tokens are stored encrypted with BEATSTREAM_SECRET_KEY, scrobbling is unavailable without it. Users can only use
 * the ListenBrainz servers listed in BEATSTREAM_LISTENBRAINZ_HOSTS, because the server sends requests to them.
 */
final class IntegrationController
{
	public const string LISTENBRAINZ = 'listenbrainz';
	public const string LASTFM = 'lastfm';
	public const array SERVICES = [self::LISTENBRAINZ, self::LASTFM];

	/** Minimum length of BEATSTREAM_SECRET_KEY. */
	public const int MIN_SECRET_LENGTH = 32;
	/** Used when BEATSTREAM_LISTENBRAINZ_HOSTS is not set. */
	private const string DEFAULT_LISTENBRAINZ_HOSTS = 'api.listenbrainz.org';
	/** Plays submitted per processQueue() call. */
	private const int BATCH_SIZE = 50;
	/** A play is given up after this many failed submissions (about two days with the delays of retryDelay()). */
	private const int MAX_ATTEMPTS = 15;
	/** Claimed queue entries are left alone by other processQueue() calls for this long. */
	private const int CLAIM_SECONDS = 300;

	// ---------------------------------------------------------------- configuration

	/**
	 * State of every service for the settings page (GET /integrations). Tokens are never returned.
	 */
	public static function describe(string $userID): array
	{
		$rows = [];
		foreach (Database::fetchAll("SELECT * FROM user_integration WHERE userID = ?", [$userID]) as $row) {
			$rows[$row['service']] = $row;
		}

		$state = fn(string $service) => [
			'available' => self::isServiceAvailable($service),
			'connected' => isset($rows[$service]),
			'remoteUsername' => $rows[$service]['remoteUsername'] ?? null,
			'isEnabled' => (bool)($rows[$service]['isEnabled'] ?? false),
			'lastError' => $rows[$service]['lastError'] ?? null,
			'lastErrorAt' => $rows[$service]['lastErrorAt'] ?? null,
			'connectedAt' => $rows[$service]['connectedAt'] ?? null,
		];

		return [
			'available' => self::isAvailable(),
			self::LISTENBRAINZ => $state(self::LISTENBRAINZ) + [
					'apiUrl' => isset($rows[self::LISTENBRAINZ]) ? ($rows[self::LISTENBRAINZ]['apiUrl'] ?? ListenBrainz::DEFAULT_API_URL) : null,
					'defaultApiUrl' => ListenBrainz::DEFAULT_API_URL,
					'allowedHosts' => self::allowedListenBrainzHosts(),
				],
			self::LASTFM => $state(self::LASTFM),
		];
	}

	public static function isServiceAvailable(string $service): bool
	{
		return self::isAvailable() && match ($service) {
				self::LISTENBRAINZ => true,
				self::LASTFM => LastFm::isConfigured(),
				default => false,
			};
	}

	/** Whether scrobbling can be used at all (BEATSTREAM_SECRET_KEY is set and libsodium is available). */
	public static function isAvailable(): bool
	{
		return self::key() !== null;
	}

	/** Key derived from BEATSTREAM_SECRET_KEY, null if it is missing or too short. */
	private static function key(): ?string
	{
		static $key = false;
		if ($key !== false) return $key;

		$secret = getenv('BEATSTREAM_SECRET_KEY');
		if ($secret === false || strlen(trim($secret)) < self::MIN_SECRET_LENGTH || !function_exists('sodium_crypto_secretbox')) return $key = null;
		try {
			return $key = sodium_crypto_generichash('beatstream-integration-token:' . trim($secret), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
		} catch (SodiumException) {
			return $key = null;
		}
	}

	// ---------------------------------------------------------------- connecting

	/**
	 * Hosts (optionally with port) users may use as ListenBrainz server, from BEATSTREAM_LISTENBRAINZ_HOSTS
	 * (separated by spaces or commas). null = every host ("*").
	 * @return string[]|null
	 */
	public static function allowedListenBrainzHosts(): ?array
	{
		$value = getenv('BEATSTREAM_LISTENBRAINZ_HOSTS');
		if ($value === false || trim($value) === '') $value = self::DEFAULT_LISTENBRAINZ_HOSTS;
		$hosts = $value
				|> trim(...)
				|> strtolower(...)
				|> (fn($x) => preg_split('/[\s,]+/', $x, -1, PREG_SPLIT_NO_EMPTY));
		return in_array('*', $hosts, true) ? null : $hosts;
	}

	/**
	 * Checks the token with the server and stores it. $apiUrl null = api.listenbrainz.org.
	 * @throws InvalidArgumentException for invalid input
	 * @throws ScrobbleException if the server rejected the token or could not be reached
	 */
	public static function connectListenBrainz(string $userID, ?string $apiUrl, string $token): void
	{
		self::requireAvailable(self::LISTENBRAINZ);
		// The token is sent in a header, so it must not contain line breaks. ListenBrainz tokens are UUIDs.
		if (!preg_match('/^[\x21-\x7E]{1,255}$/', $token)) throw new InvalidArgumentException("The token has an invalid format");

		$apiUrl = ListenBrainz::normalizeApiUrl($apiUrl ?? '');
		if ($apiUrl === '') $apiUrl = ListenBrainz::DEFAULT_API_URL;
		if (!self::isAllowedListenBrainzUrl($apiUrl)) {
			$hosts = self::allowedListenBrainzHosts();
			throw new InvalidArgumentException("This server only allows these ListenBrainz servers: " . implode(', ', $hosts ?? []));
		}

		$username = ListenBrainz::validateToken($apiUrl, $token);
		self::save($userID, self::LISTENBRAINZ, $apiUrl === ListenBrainz::DEFAULT_API_URL ? null : $apiUrl, $token, $username);
	}

	private static function requireAvailable(string $service): void
	{
		if (!self::isAvailable()) throw new InvalidArgumentException("Scrobbling is not set up on this server (BEATSTREAM_SECRET_KEY is missing)");
		if (!self::isServiceAvailable($service)) throw new InvalidArgumentException("$service is not set up on this server");
	}

	/** http(s) URL without credentials, query or fragment whose host is allowed by allowedListenBrainzHosts(). */
	public static function isAllowedListenBrainzUrl(string $url): bool
	{
		if (strlen($url) > 255 || preg_match('/[\s\x00-\x1F\x7F]/', $url)) return false;
		$parts = parse_url($url);
		if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ($parts['host'] ?? '') === '') return false;
		if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return false;

		$allowed = self::allowedListenBrainzHosts();
		if ($allowed === null) return true;

		$host = strtolower($parts['host']);
		$port = $parts['port'] ?? null;
		foreach ($allowed as $entry) {
			// Entries may also be written as URLs
			$entryParts = parse_url(str_contains($entry, '://') ? $entry : "http://$entry");
			if (!is_array($entryParts) || !isset($entryParts['host'])) continue;
			$entryPort = $entryParts['port'] ?? null;
			if (strtolower($entryParts['host']) === $host && ($entryPort === null || $entryPort === $port)) return true;
		}
		return false;
	}

	private static function save(string $userID, string $service, ?string $apiUrl, string $token, string $remoteUsername): void
	{
		Database::execute("
			INSERT INTO user_integration (userID, service, apiUrl, token, remoteUsername, isEnabled, connectedAt)
			VALUES (?, ?, ?, ?, ?, TRUE, ?)
			ON CONFLICT (userID, service) DO UPDATE SET apiUrl = EXCLUDED.apiUrl, token = EXCLUDED.token,
				remoteUsername = EXCLUDED.remoteUsername, isEnabled = TRUE, lastError = NULL, lastErrorAt = NULL,
				connectedAt = EXCLUDED.connectedAt",
			[$userID, $service, $apiUrl, self::encrypt($token), self::truncate($remoteUsername, 255), date('Y-m-d H:i:s')]);
	}

	private static function encrypt(string $plaintext): string
	{
		$key = self::key() ?? throw new RuntimeException("BEATSTREAM_SECRET_KEY is not set");
		try {
			$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		} catch (RandomException) {
			throw new RuntimeException("Error generating a nonce");
		}
		try {
			return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, $key));
		} catch (SodiumException) {
			throw new RuntimeException("Error encrypting string");
		}
	}

	/** First $length characters of a UTF-8 string (mbstring is not installed). */
	private static function truncate(string $value, int $length): string
	{
		return preg_match('/^.{0,' . $length . '}/su', $value, $matches) ? $matches[0] : substr($value, 0, $length);
	}

	/**
	 * Exchanges the token from Last.fm's redirect (see LastFm::authUrl()) for a session key and stores it.
	 * @throws InvalidArgumentException|ScrobbleException
	 */
	public static function connectLastFm(string $userID, string $token): void
	{
		self::requireAvailable(self::LASTFM);
		if (!preg_match('/^[0-9A-Za-z_-]{1,255}$/', $token)) throw new InvalidArgumentException("The Last.fm token has an invalid format");
		$session = LastFm::getSession($token);
		self::save($userID, self::LASTFM, null, $session['key'], $session['name']);
	}

	// ---------------------------------------------------------------- scrobbling

	/** @return bool false if the service is not connected */
	public static function setEnabled(string $userID, string $service, bool $enabled): bool
	{
		return Database::transaction(function () use ($userID, $service, $enabled) {
			$updated = Database::execute("UPDATE user_integration SET isEnabled = ? WHERE userID = ? AND service = ?", [$enabled, $userID, $service]);
			// Plays of the time it was turned off are not submitted later
			if (!$enabled) Database::execute("DELETE FROM scrobble_queue WHERE userID = ? AND service = ?", [$userID, $service]);
			return $updated > 0;
		});
	}

	/** @return bool false if the service was not connected */
	public static function disconnect(string $userID, string $service): bool
	{
		return Database::transaction(function () use ($userID, $service) {
			Database::execute("DELETE FROM scrobble_queue WHERE userID = ? AND service = ?", [$userID, $service]);
			return Database::execute("DELETE FROM user_integration WHERE userID = ? AND service = ?", [$userID, $service]) > 0;
		});
	}

	/** Called before the user is deleted. */
	public static function deleteUser(string $userID): void
	{
		Database::execute("DELETE FROM scrobble_queue WHERE userID = ?", [$userID]);
		Database::execute("DELETE FROM user_integration WHERE userID = ?", [$userID]);
	}

	/**
	 * Queues a play for every enabled integration of the user. Called in the transaction that records the play.
	 * $listenedAt: when the listen started ('Y-m-d H:i:s').
	 */
	public static function enqueue(int $playID, string $userID, string $listenedAt): void
	{
		$services = array_filter(
			Database::fetchIDs("SELECT service FROM user_integration WHERE userID = ? AND isEnabled = TRUE", [$userID]),
			self::isServiceAvailable(...)
		);
		foreach ($services as $service) {
			Database::execute("INSERT INTO scrobble_queue (playID, service, userID, listenedAt, nextAttemptAt) VALUES (?, ?, ?, ?, ?)",
				[$playID, $service, $userID, $listenedAt, $listenedAt]);
		}
	}

	/** Sends "now playing" to every enabled integration of the user. Errors are ignored, except rejected tokens. */
	public static function sendNowPlaying(string $userID, string $songID, ?string $albumID): void
	{
		$integrations = self::enabledIntegrations($userID);
		if ($integrations === []) return;
		$track = self::trackInfo($songID, $albumID);
		if ($track === null) return;

		foreach ($integrations as $integration) {
			try {
				match ($integration['service']) {
					self::LISTENBRAINZ => ListenBrainz::nowPlaying($integration['apiUrl'], $integration['token'], $track),
					self::LASTFM => LastFm::nowPlaying($integration['token'], $track),
				};
			} catch (ScrobbleException $e) {
				if ($e->authFailed) self::recordError($userID, $integration['service'], $e->getMessage());
			}
		}
	}

	/** @return array[] enabled integrations of the user with decrypted tokens, see integration() */
	private static function enabledIntegrations(string $userID): array
	{
		$services = Database::fetchIDs("SELECT service FROM user_integration WHERE userID = ? AND isEnabled = TRUE", [$userID]);
		return array_map(fn(string $service) => self::integration($userID, $service), $services)
				|> array_filter(...)
				|> array_values(...);
	}

	/**
	 * The enabled integration with its decrypted token and the ListenBrainz server (apiUrl), null if it is not
	 * connected, disabled, not available on this server or its token can't be decrypted (secret key changed).
	 * @return array{userID: string, service: string, apiUrl: ?string, token: string}|null
	 */
	private static function integration(string $userID, string $service): ?array
	{
		if (!self::isServiceAvailable($service)) return null;
		$row = Database::fetchOne("SELECT apiUrl, token FROM user_integration WHERE userID = ? AND service = ? AND isEnabled = TRUE", [$userID, $service]);
		if ($row === null) return null;

		$token = self::decrypt($row['token']);
		if ($token === null) {
			self::recordError($userID, $service, "The token can't be read anymore (the server's secret key changed), please reconnect");
			return null;
		}
		$apiUrl = $service === self::LISTENBRAINZ ? ($row['apiUrl'] ?? ListenBrainz::DEFAULT_API_URL) : null;
		// The allowlist may have been narrowed since the user connected
		if ($apiUrl !== null && !self::isAllowedListenBrainzUrl($apiUrl)) {
			self::recordError($userID, $service, "This ListenBrainz server is not allowed on this BeatStream server anymore");
			return null;
		}
		return ['userID' => $userID, 'service' => $service, 'apiUrl' => $apiUrl, 'token' => $token];
	}

	private static function decrypt(string $stored): ?string
	{
		$key = self::key();
		if ($key === null || !str_starts_with($stored, 'v1:')) return null;
		$data = base64_decode(substr($stored, 3), true);
		if ($data === false || strlen($data) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;

		try {
			$plaintext = sodium_crypto_secretbox_open(substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
		} catch (SodiumException) {
			throw new RuntimeException("Error decrypting the string");
		}
		return $plaintext === false ? null : $plaintext;
	}

	private static function recordError(string $userID, string $service, string $message): void
	{
		Database::execute("UPDATE user_integration SET lastError = ?, lastErrorAt = ? WHERE userID = ? AND service = ?",
			[self::truncate($message, 1000), date('Y-m-d H:i:s'), $userID, $service]);
	}

	/**
	 * Track data for the services. The album and track number are only known if the song was played from an album.
	 * null if the song does not exist (anymore) or has no artist.
	 * @return array{title: string, artist: string, album: ?string, trackNumber: ?int, durationMs: int, isrc: ?string, listenedAt: ?int}|null
	 */
	public static function trackInfo(string $songID, ?string $albumID, ?int $listenedAt = null): ?array
	{
		includeController(ControllerType::SONG_CONTROLLER);
		$song = SongController::getSongByID($songID);
		if ($song === null || $song->getArtists() === []) return null;

		$album = null;
		$trackNumber = null;
		if ($albumID !== null) {
			$row = Database::fetchOne("
				SELECT album.title, in_album.songIndex
				FROM in_album
				JOIN album ON album.albumID = in_album.albumID
				WHERE in_album.albumID = ? AND in_album.songID = ?", [$albumID, $songID]);
			if ($row !== null) {
				$album = (string)$row['title'];
				$trackNumber = $row['songIndex'] === null ? null : (int)$row['songIndex'] + 1;
			}
		}

		$isrc = $song->getIsrc();
		return [
			'title' => $song->getTitle(),
			'artist' => implode(', ', $song->getArtists()),
			'album' => $album,
			'trackNumber' => $trackNumber,
			'durationMs' => $song->getSongLength(),
			'isrc' => $isrc === null || trim($isrc) === '' ? null : trim($isrc),
			'listenedAt' => $listenedAt,
		];
	}

	/**
	 * Submits queued plays whose next attempt is due, of one user or (CLI) of everyone.
	 * @return array{sent: int, retry: int, dropped: int}
	 */
	public static function processQueue(?string $userID = null, int $limit = self::BATCH_SIZE): array
	{
		$stats = ['sent' => 0, 'retry' => 0, 'dropped' => 0];
		$now = time();

		// Claim the entries first (pushing their next attempt into the future), so parallel calls don't submit them twice
		$params = [date('Y-m-d H:i:s', $now + self::CLAIM_SECONDS), date('Y-m-d H:i:s', $now)];
		$userCondition = '';
		if ($userID !== null) {
			$userCondition = 'AND userID = ?';
			$params[] = $userID;
		}
		$params[] = $limit;
		$claimed = Database::fetchAll("
			UPDATE scrobble_queue SET nextAttemptAt = ?, attempts = attempts + 1
			WHERE (playID, service) IN (
				SELECT playID, service FROM scrobble_queue
				WHERE nextAttemptAt <= ? $userCondition
				ORDER BY listenedAt
				LIMIT ?
				FOR UPDATE SKIP LOCKED)
			RETURNING playID, service, userID, listenedAt, attempts", $params);
		if ($claimed === []) return $stats;

		$plays = [];
		$playIDs = array_map(fn(array $row) => (int)$row['playID'], $claimed);
		foreach (Database::fetchAll("SELECT playID, songID, albumID FROM plays WHERE playID IN (" . Database::placeholders(count($playIDs)) . ")", $playIDs) as $play) {
			$plays[(int)$play['playID']] = $play;
		}

		$groups = [];
		foreach ($claimed as $row) $groups[$row['userID'] . '|' . $row['service']][] = $row;

		foreach ($groups as $rows) {
			$integration = self::integration($rows[0]['userID'], $rows[0]['service']);
			$entries = [];
			foreach ($rows as $row) {
				$play = $plays[(int)$row['playID']] ?? null;
				$track = $play === null ? null : self::trackInfo((string)$play['songID'], $play['albumID'] === null ? null : (string)$play['albumID'], strtotime($row['listenedAt']));
				if ($integration === null || $track === null) {
					self::dequeue([$row]);
					$stats['dropped']++;
					continue;
				}
				$entries[] = ['row' => $row, 'track' => $track];
			}
			if ($entries !== []) self::submit($integration, $entries, $stats);
		}
		return $stats;
	}

	private static function dequeue(array $rows): void
	{
		foreach ($rows as $row) {
			Database::execute("DELETE FROM scrobble_queue WHERE playID = ? AND service = ?", [(int)$row['playID'], $row['service']]);
		}
	}

	/**
	 * Submits the plays of one integration. A batch that is rejected as invalid is split up, so one bad play does not
	 * take the others with it.
	 * @param array{row?: array, track?: array}[] $entries
	 */
	private static function submit(array $integration, array $entries, array &$stats): void
	{
		$max = $integration['service'] === self::LASTFM ? LastFm::MAX_LISTENS_PER_REQUEST : ListenBrainz::MAX_LISTENS_PER_REQUEST;
		foreach (array_chunk($entries, $max) as $chunk) {
			$rows = array_column($chunk, 'row');
			try {
				$tracks = array_column($chunk, 'track');
				match ($integration['service']) {
					self::LISTENBRAINZ => ListenBrainz::submit($integration['apiUrl'], $integration['token'], $tracks),
					self::LASTFM => LastFm::submit($integration['token'], $tracks),
				};
				self::dequeue($rows);
				self::clearError($integration['userID'], $integration['service']);
				$stats['sent'] += count($rows);
			} catch (ScrobbleException $e) {
				if ($e->permanent && !$e->authFailed && count($chunk) > 1) {
					foreach ($chunk as $entry) self::submit($integration, [$entry], $stats);
					continue;
				}
				self::handleFailure($integration, $rows, $e, $stats);
				// The token won't work for the next chunk either
				if ($e->authFailed) break;
			}
		}
	}

	private static function clearError(string $userID, string $service): void
	{
		Database::execute("UPDATE user_integration SET lastError = NULL, lastErrorAt = NULL WHERE userID = ? AND service = ? AND lastError IS NOT NULL",
			[$userID, $service]);
	}

	// ---------------------------------------------------------------- encryption

	private static function handleFailure(array $integration, array $rows, ScrobbleException $e, array &$stats): void
	{
		$retry = [];
		$drop = [];
		foreach ($rows as $row) {
			if ($e->permanent || (int)$row['attempts'] >= self::MAX_ATTEMPTS) $drop[] = $row; else $retry[] = $row;
		}

		self::dequeue($drop);
		$stats['dropped'] += count($drop);
		foreach ($retry as $row) {
			Database::execute("UPDATE scrobble_queue SET nextAttemptAt = ? WHERE playID = ? AND service = ?",
				[date('Y-m-d H:i:s', time() + self::retryDelay((int)$row['attempts'])), (int)$row['playID'], $row['service']]);
		}
		$stats['retry'] += count($retry);

		$message = $e->getMessage();
		if ($drop !== [] && !$e->permanent) $message .= " (gave up after " . self::MAX_ATTEMPTS . " attempts)";
		elseif ($retry !== []) $message .= " (will be retried)";
		self::recordError($integration['userID'], $integration['service'], $message);
	}

	/** Seconds until the next attempt: 1, 2, 4, ... minutes, at most 6 hours. */
	private static function retryDelay(int $attempts): int
	{
		return min(60 * 2 ** max(0, min($attempts - 1, 20)), 6 * 3600);
	}

	/**
	 * Runs $task after the response was sent to the client (PHP-FPM), so the client does not wait for the scrobbling
	 * services. Without PHP-FPM it runs at the end of the request. Errors are logged.
	 */
	public static function afterResponse(callable $task): void
	{
		register_shutdown_function(static function () use ($task): void {
			if (http_response_code() >= 400) return;
			ignore_user_abort(true);
			if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
			set_time_limit(120);
			try {
				$task();
			} catch (Throwable $e) {
				error_log("BeatStream scrobbling: " . $e->getMessage());
			}
		});
	}
}
