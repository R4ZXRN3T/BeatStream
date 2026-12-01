<?php

includeController(ControllerType::HTTP_CLIENT);

/**
 * Client for the Last.fm scrobbling API (https://www.last.fm/api/scrobbling). Needs an API account of whoever runs
 * this server: BEATSTREAM_LASTFM_API_KEY and BEATSTREAM_LASTFM_SHARED_SECRET.
 *
 * Users connect with the web authentication flow: authUrl() sends them to Last.fm, which redirects back with a token
 * that getSession() exchanges for a session key (stored as the integration's token, it does not expire).
 * Tracks have the format of IntegrationController::trackInfo().
 */
final class LastFm
{
	private const string API_URL = 'https://ws.audioscrobbler.com/2.0/';
	private const string AUTH_URL = 'https://www.last.fm/api/auth/';
	/** track.scrobble accepts at most 50 scrobbles per request. */
	public const int MAX_LISTENS_PER_REQUEST = 50;
	/** Last.fm ignores tracks shorter than 30 seconds. */
	public const int MIN_DURATION_MS = 30_000;

	/** Error codes worth retrying: 8 operation failed, 11 service offline, 16 temporarily unavailable, 29 rate limit, 10/26 invalid/suspended API key (fixed by the server admin). */
	private const array TEMPORARY_ERRORS = [8, 10, 11, 16, 26, 29];
	/** 4 invalid token, 9 invalid session key, 14 token not authorized, 15 token expired */
	private const array AUTH_ERRORS = [4, 9, 14, 15];

	public static function isConfigured(): bool
	{
		return self::apiKey() !== null && self::secret() !== null;
	}

	/** Last.fm page where the user allows BeatStream to scrobble, redirects to $callbackUrl?...&token=... afterwards. */
	public static function authUrl(string $callbackUrl): string
	{
		return self::AUTH_URL . '?' . http_build_query(['api_key' => self::apiKey(), 'cb' => $callbackUrl]);
	}

	/**
	 * @return array{key: string, name: string} session key and Last.fm user name
	 * @throws ScrobbleException
	 */
	public static function getSession(string $token): array
	{
		$data = self::call('auth.getSession', ['token' => $token]);
		$key = $data['session']['key'] ?? null;
		$name = $data['session']['name'] ?? null;
		if (!is_string($key) || !is_string($name)) throw new ScrobbleException("Unexpected answer from Last.fm", true);
		return ['key' => $key, 'name' => $name];
	}

	/** @throws ScrobbleException */
	public static function nowPlaying(string $sessionKey, array $track): void
	{
		if (!self::isScrobblable($track)) return;
		$params = ['sk' => $sessionKey, 'artist' => $track['artist'], 'track' => $track['title']];
		if ($track['album'] !== null) $params['album'] = $track['album'];
		if ($track['trackNumber'] !== null) $params['trackNumber'] = $track['trackNumber'];
		if ($track['durationMs'] > 0) $params['duration'] = intdiv($track['durationMs'], 1000);
		self::call('track.updateNowPlaying', $params);
	}

	/**
	 * @param array[] $tracks with listenedAt, at most MAX_LISTENS_PER_REQUEST
	 * @throws ScrobbleException
	 */
	public static function submit(string $sessionKey, array $tracks): void
	{
		$tracks = array_values(array_filter($tracks, self::isScrobblable(...)));
		if ($tracks === []) return;

		$params = ['sk' => $sessionKey];
		foreach ($tracks as $i => $track) {
			$params["artist[$i]"] = $track['artist'];
			$params["track[$i]"] = $track['title'];
			$params["timestamp[$i]"] = $track['listenedAt'];
			if ($track['album'] !== null) $params["album[$i]"] = $track['album'];
			if ($track['trackNumber'] !== null) $params["trackNumber[$i]"] = $track['trackNumber'];
			if ($track['durationMs'] > 0) $params["duration[$i]"] = intdiv($track['durationMs'], 1000);
		}
		self::call('track.scrobble', $params);
	}

	/** Songs of unknown length are sent, Last.fm decides. */
	private static function isScrobblable(array $track): bool
	{
		return $track['durationMs'] <= 0 || $track['durationMs'] >= self::MIN_DURATION_MS;
	}

	/**
	 * Signed POST request to the API.
	 * @throws ScrobbleException
	 */
	private static function call(string $method, array $params): array
	{
		if (!self::isConfigured()) throw new ScrobbleException("Last.fm is not configured on this server");

		$params = array_map('strval', $params + ['method' => $method, 'api_key' => self::apiKey()]);
		$params['api_sig'] = self::signature($params);
		$params['format'] = 'json';

		$response = HttpClient::request('POST', self::API_URL, ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
			http_build_query($params, '', '&', PHP_QUERY_RFC3986));
		$data = HttpClient::json($response);

		if (isset($data['error'])) {
			$code = (int)$data['error'];
			$message = is_string($data['message'] ?? null) ? $data['message'] : "error $code";
			if (in_array($code, self::AUTH_ERRORS, true)) throw new ScrobbleException("Last.fm rejected the session, please reconnect ($message)", true, true);
			throw new ScrobbleException("Last.fm: $message", !in_array($code, self::TEMPORARY_ERRORS, true));
		}

		$status = $response['status'];
		if ($status === 0) throw new ScrobbleException("Could not reach Last.fm: " . $response['error']);
		if ($status < 200 || $status >= 300) throw new ScrobbleException("Last.fm is not available right now (HTTP $status)", $status >= 400 && $status < 500 && $status !== 429);
		return $data;
	}

	/** md5 of all parameters (except format and callback) sorted by name as <name><value>, followed by the shared secret. */
	private static function signature(array $params): string
	{
		unset($params['format'], $params['callback']);
		ksort($params, SORT_STRING);
		$string = '';
		foreach ($params as $name => $value) $string .= $name . $value;
		return md5($string . self::secret());
	}

	private static function apiKey(): ?string
	{
		return self::env('BEATSTREAM_LASTFM_API_KEY');
	}

	private static function secret(): ?string
	{
		return self::env('BEATSTREAM_LASTFM_SHARED_SECRET');
	}

	private static function env(string $name): ?string
	{
		$value = getenv($name);
		return $value === false || trim($value) === '' ? null : trim($value);
	}
}
