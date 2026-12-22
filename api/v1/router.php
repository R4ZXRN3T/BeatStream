<?php

declare(strict_types=1);

require_once __DIR__ . '/Api.php';

class Router
{
	/**
	 * Values route parameters accept besides IDs (case-insensitive, passed to the endpoint in upper case).
	 * LM = the caller's Liked Music, e.g. /playlists/LM/songs (see PlaylistController::resolveID()).
	 * Endpoints of other entities simply don't find an entity with that ID.
	 */
	public const array PARAMETER_ALIASES = ['LM'];

	private array $routes = [];

	public function __construct(private readonly string $prefix = '/api/v1')
	{
	}

	public function get(string $pattern, string $endpoint): void
	{
		$this->add('GET', $pattern, $endpoint);
	}

	public function add(string $method, string $pattern, string $endpoint): void
	{
		$this->routes[] = ['method' => strtoupper($method), 'pattern' => $pattern, 'endpoint' => $endpoint];
	}

	public function post(string $pattern, string $endpoint): void
	{
		$this->add('POST', $pattern, $endpoint);
	}

	public function put(string $pattern, string $endpoint): void
	{
		$this->add('PUT', $pattern, $endpoint);
	}

	public function patch(string $pattern, string $endpoint): void
	{
		$this->add('PATCH', $pattern, $endpoint);
	}

	public function delete(string $pattern, string $endpoint): void
	{
		$this->add('DELETE', $pattern, $endpoint);
	}

	/**
	 * Matches the current request, executes the endpoint and turns exceptions into JSON errors.
	 */
	public function dispatch(): void
	{
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
		if ($method === 'HEAD') $method = 'GET';
		// PHP < 8.4 only parses multipart bodies of POST requests, so clients tunnel PATCH/PUT/DELETE uploads through POST
		$override = strtoupper($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? '');
		if ($method === 'POST' && in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) $method = $override;

		$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
		$prefixPosition = strpos($path, $this->prefix);
		if ($prefixPosition !== false) $path = substr($path, $prefixPosition + strlen($this->prefix));
		$path = '/' . trim($path, '/');

		$allowedMethods = [];

		try {
			foreach ($this->routes as $route) {
				$params = $this->match($route['pattern'], $path);
				if ($params === null) continue;

				if ($route['method'] !== $method) {
					$allowedMethods[] = $route['method'];
					continue;
				}

				$endpoint = __DIR__ . '/endpoints/' . $route['endpoint'];
				if (!is_file($endpoint)) throw new ApiException('Endpoint not implemented', 501);

				$body = $this->getRequestBody();
				Api::$params = $params;
				Api::$body = $body;

				// $params and $body are available inside the endpoint.
				require $endpoint;
				return;
			}

			if ($allowedMethods !== []) {
				header('Allow: ' . implode(', ', array_unique($allowedMethods)));
				throw new ApiException('Method not allowed', 405);
			}
			throw new ApiException('Endpoint not found', 404);
		} catch (ApiException $e) {
			$this->error($e->getMessage(), $e->status);
		} catch (InvalidArgumentException $e) {
			$this->error($e->getMessage(), 400);
		} catch (PDOException $e) {
			[$status, $message] = match ((string)($e->errorInfo[0] ?? $e->getCode())) {
				'23505' => [409, 'Duplicate entry'],
				'23503' => [409, 'Foreign key constraint failed'],
				'23514' => [400, 'Check constraint failed'],
				default => [500, 'Database error'],
			};
			$this->unexpectedError($message, $status, $e);
		} catch (Throwable $e) {
			$this->unexpectedError('Internal server error', 500, $e);
		}
	}

	/**
	 * Matches patterns like /songs/{id} or /playlists/{id}/songs/{songID}. Parameters only match IDs (see Database::isValidID())
	 * and the PARAMETER_ALIASES.
	 */
	private function match(string $pattern, string $path): ?array
	{
		$parameterNames = [];
		$aliases = implode('|', array_map(fn(string $alias) => preg_quote($alias, '#'), self::PARAMETER_ALIASES));

		$regex = preg_replace_callback('#\{([a-zA-Z_][a-zA-Z0-9_]*)}#', function ($matches) use (&$parameterNames, $aliases) {
			$parameterNames[] = $matches[1];
			return '([0-9A-Za-z]{' . Database::ID_LENGTH . '}|(?i:' . $aliases . '))';
		}, $pattern);

		if (!preg_match('#^' . $regex . '/?$#', $path, $matches)) return null;
		array_shift($matches);

		$params = [];
		foreach ($parameterNames as $index => $name) {
			$value = $matches[$index];
			$params[$name] = in_array(strtoupper($value), self::PARAMETER_ALIASES, true) ? strtoupper($value) : Database::normalizeID($value);
		}
		return $params;
	}

	/**
	 * Parses JSON bodies, and form-encoded bodies for methods PHP does not parse itself (PATCH, PUT, DELETE).
	 */
	private function getRequestBody(): ?array
	{
		$contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

		if (str_contains($contentType, 'application/json')) {
			$contents = file_get_contents('php://input');
			if ($contents === false || $contents === '') return null;

			$body = json_decode($contents, true);
			if (!is_array($body)) throw new ApiException('Invalid JSON body', 400);
			return $body;
		}

		if ($method !== 'POST' && str_contains($contentType, 'application/x-www-form-urlencoded')) {
			parse_str((string)file_get_contents('php://input'), $body);
			return $body;
		}

		return null;
	}

	private function error(string $message, int $status): void
	{
		if (headers_sent()) return;
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Error response for an exception that wasn't meant for the client (database errors, bugs). The exception with its
	 * stack trace goes to the PHP error log (docker logs) under a short reference, which the response contains as well.
	 * The exception's message is only sent with display_errors on (development, docker/php/php.dev.ini): in production
	 * it could reveal queries, table names or file paths.
	 */
	private function unexpectedError(string $message, int $status, Throwable $e): void
	{
		$reference = bin2hex(random_bytes(4));
		error_log("BeatStream API error $reference (HTTP $status): $e");
		$details = filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN) ? ': ' . $e->getMessage() : '';
		$this->error("$message$details (reference $reference)", $status);
	}
}
