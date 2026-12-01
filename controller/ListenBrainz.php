<?php

includeController(ControllerType::HTTP_CLIENT);

/**
 * Client for the ListenBrainz API (https://listenbrainz.readthedocs.io/en/latest/users/api/core.html), also for
 * self-hosted servers. $apiUrl is the server's API root, e.g. https://api.listenbrainz.org.
 * Tracks have the format of IntegrationController::trackInfo().
 */
final class ListenBrainz
{
	public const string DEFAULT_API_URL = 'https://api.listenbrainz.org';
	/** listen_type "import" accepts up to 1000 listens, IntegrationController sends far fewer at once. */
	public const int MAX_LISTENS_PER_REQUEST = 100;

	/**
	 * Checks the token and returns the ListenBrainz username it belongs to.
	 * @throws ScrobbleException
	 */
	public static function validateToken(string $apiUrl, string $token): string
	{
		$response = HttpClient::request('GET', "$apiUrl/1/validate-token", self::headers($token));
		self::check($response);
		$data = HttpClient::json($response);
		if (($data['valid'] ?? false) !== true || !is_string($data['user_name'] ?? null)) {
			throw new ScrobbleException("ListenBrainz rejected the token", true, true);
		}
		return $data['user_name'];
	}

	private static function headers(string $token): array
	{
		return ["Authorization: Token $token", 'Accept: application/json'];
	}

	/**
	 * Throws for anything but a 2xx response. The response body is not passed on: with a custom server it could come
	 * from anywhere the allowlist permits, and the messages end up in the user's settings.
	 * @throws ScrobbleException
	 */
	private static function check(array $response): void
	{
		$status = $response['status'];
		if ($status >= 200 && $status < 300) return;
		match (true) {
			$status === 0 => throw new ScrobbleException("Could not reach the ListenBrainz server: " . $response['error']),
			$status === 401 => throw new ScrobbleException("ListenBrainz rejected the token, please reconnect", true, true),
			$status === 429, $status >= 500 => throw new ScrobbleException("ListenBrainz is not available right now (HTTP $status)"),
			$status >= 300 && $status < 400 => throw new ScrobbleException("The ListenBrainz server answered with a redirect (HTTP $status), check the API URL", true),
			default => throw new ScrobbleException("ListenBrainz rejected the request (HTTP $status)", true),
		};
	}

	/** @throws ScrobbleException */
	public static function nowPlaying(string $apiUrl, string $token, array $track): void
	{
		self::send($apiUrl, $token, 'playing_now', [['track_metadata' => self::metadata($track)]]);
	}

	private static function send(string $apiUrl, string $token, string $listenType, array $payload): void
	{
		try {
			$body = json_encode(['listen_type' => $listenType, 'payload' => $payload], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			throw new RuntimeException("Error encoding json");
		}
		$headers = self::headers($token);
		$headers[] = 'Content-Type: application/json';
		self::check(HttpClient::request('POST', "$apiUrl/1/submit-listens", $headers, $body));
	}

	private static function metadata(array $track): array
	{
		$info = ['media_player' => 'BeatStream', 'submission_client' => 'BeatStream'];
		if ($track['durationMs'] > 0) $info['duration_ms'] = $track['durationMs'];
		if ($track['isrc'] !== null) $info['isrc'] = $track['isrc'];
		if ($track['trackNumber'] !== null) $info['tracknumber'] = $track['trackNumber'];

		$metadata = ['artist_name' => $track['artist'], 'track_name' => $track['title']];
		if ($track['album'] !== null) $metadata['release_name'] = $track['album'];
		$metadata['additional_info'] = $info;
		return $metadata;
	}

	/**
	 * @param array[] $tracks with listenedAt, at most MAX_LISTENS_PER_REQUEST
	 * @throws ScrobbleException
	 */
	public static function submit(string $apiUrl, string $token, array $tracks): void
	{
		if ($tracks === []) return;
		$payload = array_map(fn(array $track) => [
			'listened_at' => $track['listenedAt'],
			'track_metadata' => self::metadata($track),
		], $tracks);
		// "single" must contain exactly one listen
		self::send($apiUrl, $token, count($payload) === 1 ? 'single' : 'import', $payload);
	}

	/**
	 * API root from user input: trims slashes and a trailing "/1" (the API version), so both
	 * "https://lb.example.com" and "https://lb.example.com/1/" work.
	 */
	public static function normalizeApiUrl(string $url): string
	{
		$url = rtrim(trim($url), '/');
		if (str_ends_with($url, '/1')) $url = substr($url, 0, -2);
		return rtrim($url, '/');
	}
}
