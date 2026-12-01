<?php

/**
 * Failed request to a scrobbling service (ListenBrainz, Last.fm).
 * $permanent: repeating the request won't help (e.g. invalid data), so it is not retried.
 * $authFailed: the user's token was rejected, they have to reconnect the service.
 */
class ScrobbleException extends RuntimeException
{
	public function __construct(string $message, public readonly bool $permanent = false, public readonly bool $authFailed = false)
	{
		parent::__construct($message);
	}
}

/**
 * Minimal HTTP client for the scrobbling services, based on PHP's stream wrappers (no curl needed).
 * Redirects are not followed, so a server on the ListenBrainz allowlist can't send requests elsewhere.
 */
final class HttpClient
{
	/** Responses are cut off after this many bytes, the services only return small JSON documents. */
	private const int MAX_RESPONSE_BYTES = 1_000_000;

	/**
	 * @param string[] $headers e.g. ["Content-Type: application/json"]
	 * @return array{status: int, body: string, error: ?string} status 0 if the server could not be reached
	 */
	public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 10): array
	{
		$scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
		if ($scheme !== 'http' && $scheme !== 'https') return ['status' => 0, 'body' => '', 'error' => 'Only http and https URLs are supported'];

		$headers[] = 'User-Agent: BeatStream';
		$headers[] = 'Connection: close';
		$options = [
			'http' => [
				'method' => $method,
				'header' => implode("\r\n", $headers),
				'timeout' => $timeout,
				'ignore_errors' => true, // return the body of 4xx/5xx responses instead of failing
				'follow_location' => 0,
				'protocol_version' => 1.1,
			],
		];
		if ($body !== null) $options['http']['content'] = $body;

		error_clear_last();
		$stream = @fopen($url, 'rb', false, stream_context_create($options));
		if ($stream === false) {
			$error = error_get_last()['message'] ?? 'Connection failed';
			// "fopen(https://...): Failed to open stream: ..." -> only the reason
			$error = preg_replace('/^.*?: Failed to open stream: /i', '', $error);
			return ['status' => 0, 'body' => '', 'error' => $error];
		}

		// wrapper_data holds the response headers, including the status line of every response
		$status = 0;
		foreach (stream_get_meta_data($stream)['wrapper_data'] ?? [] as $line) {
			if (is_string($line) && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches)) $status = (int)$matches[1];
		}
		$content = stream_get_contents($stream, self::MAX_RESPONSE_BYTES);
		fclose($stream);

		return ['status' => $status, 'body' => $content === false ? '' : $content, 'error' => null];
	}

	/** Decoded JSON object of a response, [] if the body is not a JSON object. */
	public static function json(array $response): array
	{
		$data = json_decode($response['body'], true);
		return is_array($data) ? $data : [];
	}
}
