<?php

includeController(ControllerType::USER_CONTROLLER);
includeController(ControllerType::API_CONTROLLER);

/**
 * Thrown by endpoints and helpers, turned into a JSON error response by the router.
 */
class ApiException extends RuntimeException
{
	public function __construct(string $message, public readonly int $status = 400)
	{
		parent::__construct($message);
	}
}

/**
 * Request, response and authentication helpers for API v1 endpoints.
 *
 * Input values are read from the JSON / form-encoded request body first, then $_POST, then $_GET.
 */
final class Api
{
	/** sortBy value of the list endpoints that orders by the user's taste, see forYou(). */
	public const string FOR_YOU = 'forYou';
	/** Route parameters, e.g. ['id' => 'ab3xz9k'] for /songs/{id}. IDs are lowercased by the router. */
	public static array $params = [];
	/** Parsed request body for JSON and (non-POST) form-encoded requests. */
	public static ?array $body = null;

	// ---------------------------------------------------------------- responses
	/** @var array|false|null cached auth context, false = not logged in, null = not resolved yet */
	private static array|false|null $auth = null;

	public static function success(string $message, int $status = 200, array $extra = []): never
	{
		self::json(["success" => true, "message" => $message] + $extra, $status);
	}

	public static function json(mixed $data, int $status = 200): never
	{
		try {
			$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			throw new RuntimeException("Could not encode the response: " . $e->getMessage(), 0, $e);
		}
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		echo $json;
		exit();
	}

	/**
	 * Streams a file, supporting HTTP range requests (needed for seeking in <audio> elements).
	 * $immutable: the URL always returns this file, so browsers may cache it for a year.
	 */
	public static function sendFile(?string $path, string $mimeType, ?string $downloadName = null, bool $immutable = true): never
	{
		if ($path === null || !is_file($path)) self::error("File not found", 404);

		$size = filesize($path);
		$start = 0;
		$end = $size - 1;

		header('Content-Type: ' . $mimeType);
		header('Accept-Ranges: bytes');
		header($immutable ? 'Cache-Control: private, max-age=31536000, immutable' : 'Cache-Control: private, no-cache');
		if ($downloadName !== null) {
			$fallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', $downloadName);
			header("Content-Disposition: attachment; filename=\"$fallback\"; filename*=UTF-8''" . rawurlencode($downloadName));
		}

		$range = $_SERVER['HTTP_RANGE'] ?? null;
		if ($range !== null && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $matches) && ($matches[1] !== '' || $matches[2] !== '')) {
			if ($matches[1] === '') {
				$start = max(0, $size - (int)$matches[2]);
			} else {
				$start = (int)$matches[1];
				if ($matches[2] !== '') $end = min((int)$matches[2], $size - 1);
			}

			if ($start > $end || $start >= $size) {
				http_response_code(416);
				header("Content-Range: bytes */$size");
				exit();
			}

			http_response_code(206);
			header("Content-Range: bytes $start-$end/$size");
		} else {
			http_response_code(200);
		}

		$remaining = $end - $start + 1;
		header("Content-Length: $remaining");
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit();

		// release the session lock so the "play" call (and others) aren't blocked
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}

		set_time_limit(0);          // a stream may legitimately run as long as the song
		ignore_user_abort(false);   // stop when the browser disconnects or seeks

		// make sure nothing buffers the output
		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		$handle = fopen($path, 'rb');
		fseek($handle, $start);
		while ($remaining > 0 && !feof($handle)) {
			if (connection_aborted()) break;

			$chunk = fread($handle, min(65536, $remaining));
			if ($chunk === false || $chunk === '') break;

			echo $chunk;
			$remaining -= strlen($chunk);
			flush();
		}
		fclose($handle);
		exit();
	}

	// ---------------------------------------------------------------- authentication

	public static function error(string $message, int $status = 400): never
	{
		throw new ApiException($message, $status);
	}

	public static function requireAdmin(): array
	{
		$auth = self::requireAccess();
		if (!$auth["isAdmin"]) self::error("User does not have admin access", 403);
		return $auth;
	}

	/** Logged in and access granted. */
	public static function requireAccess(): array
	{
		$auth = self::requireLogin();
		if (!$auth["hasAccess"]) self::error("User does not have access", 403);
		return $auth;
	}

	/** Logged in, with or without access. */
	public static function requireLogin(): array
	{
		return self::currentUser() ?? self::error("User is not logged in", 401);
	}

	/**
	 * Resolves the caller from an API key (X-API-Key header, "Authorization: Bearer" header or api_key parameter)
	 * or, if no key is given, from the session.
	 *
	 * An API key only grants admin rights if it was created with adminAccess AND its user still is an admin.
	 *
	 * @return array{user: User, userID: string, hasAccess: bool, isAdmin: bool, viaApiKey: bool}|null
	 */
	public static function currentUser(): ?array
	{
		if (self::$auth !== null) return self::$auth ?: null;

		$apiKey = self::apiKeyFromRequest();
		if ($apiKey !== null) {
			$status = ApiController::apiKeyStatus($apiKey);
			if (!$status["valid"]) self::error($status["status"], 401);

			$user = $status["userID"] === null ? null : UserController::getUserByID($status["userID"]);
			if ($user === null) self::error("API key is invalid", 401);

			return self::$auth = [
				"user" => $user,
				"userID" => $user->getUserID(),
				"hasAccess" => $user->hasAccess(),
				"isAdmin" => $status["adminAccess"] && $user->isAdmin(),
				"viaApiKey" => true,
			];
		}

		// read_and_close releases the session lock immediately. Otherwise a long running request (e.g. audio
		// streaming) holds the lock and every other request of the same session waits until it has finished.
		// Endpoints that write to the session (login/logout) call session_start() again themselves.
		if (session_status() === PHP_SESSION_NONE) session_start(['read_and_close' => true]);
		$userID = $_SESSION["userID"] ?? null;
		$user = $userID === null ? null : UserController::getUserByID((string)$userID);
		if ($user === null) {
			self::$auth = false;
			return null;
		}
		self::keepSessionAlive();

		return self::$auth = [
			"user" => $user,
			"userID" => $user->getUserID(),
			"hasAccess" => $user->hasAccess(),
			"isAdmin" => $user->isAdmin(),
			"viaApiKey" => false,
		];
	}

	private static function apiKeyFromRequest(): ?string
	{
		$header = $_SERVER['HTTP_X_API_KEY'] ?? null;
		if ($header !== null && $header !== '') return $header;

		$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
		if (preg_match('/^Bearer\s+(\S+)$/i', $authorization, $matches)) return $matches[1];

		$key = self::$body['api_key'] ?? $_POST['api_key'] ?? $_GET['api_key'] ?? null;
		return is_string($key) && $key !== '' ? $key : null;
	}

	/**
	 * read_and_close never writes the session, so its modification time would stay at the login and the garbage
	 * collector would delete it session.gc_maxlifetime seconds later, even while the user is active. Every few minutes
	 * the session is therefore opened for writing (holding the lock only for this moment) to mark it as used.
	 */
	private static function keepSessionAlive(): void
	{
		$refreshed = (int)($_SESSION['refreshedAt'] ?? 0);
		if (time() - $refreshed < 300 || headers_sent() || session_status() !== PHP_SESSION_NONE) return;

		session_start();
		$_SESSION['refreshedAt'] = time();
		session_write_close();
	}

	// ---------------------------------------------------------------- input

	/**
	 * Admins may act for any artist, everyone else only for releases they are credited on.
	 * @param string[] $artistIDs
	 */
	public static function requireArtistOrAdmin(array $auth, array $artistIDs): void
	{
		if ($auth["isAdmin"]) return;
		$ownArtistID = UserController::getUserArtistID($auth["userID"]);
		if ($ownArtistID === null || !in_array($ownArtistID, $artistIDs, true)) {
			self::error("You can only create releases you are credited on", 403);
		}
	}

	/** Route parameter, e.g. Api::param('id') for /songs/{id}. */
	public static function param(string $name = 'id'): string
	{
		return self::$params[$name] ?? self::error("Missing route parameter: $name");
	}

	/**
	 * PHP only parses multipart bodies of POST requests itself. For real PATCH/PUT uploads this fills $_POST and $_FILES
	 * with request_parse_body() on PHP 8.4+. Older versions need the request tunneled through POST with an
	 * "X-HTTP-Method-Override" header (see Router::dispatch()), which components/api.js does automatically.
	 */
	public static function parseMultipartBody(): void
	{
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || self::$body !== null) return;
		if (!str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) return;

		if (function_exists('request_parse_body')) {
			try {
				[$_POST, $_FILES] = request_parse_body();
			} catch (Exception $e) { // RequestParseBodyException, which doesn't exist before PHP 8.4
				self::error("Invalid multipart body: " . $e->getMessage());
			}
			return;
		}
		self::error("This server can't parse multipart bodies of non-POST requests. Send a POST request with the header 'X-HTTP-Method-Override: " . $_SERVER['REQUEST_METHOD'] . "' instead.", 415);
	}

	/**
	 * Multi-line text (lyrics, descriptions), see normalizeText(). Null if missing or blank.
	 */
	public static function text(string $key, bool $required = false): ?string
	{
		$value = self::input($key);
		if (is_array($value)) self::error("Parameter '$key' must be a string");
		$value = $value === null ? null : self::normalizeText((string)$value);
		if ($value === null && $required) self::error("Missing required parameter: $key");
		return $value;
	}

	public static function input(string $key, mixed $default = null): mixed
	{
		return self::$body[$key] ?? $_POST[$key] ?? $_GET[$key] ?? $default;
	}

	/**
	 * Unifies line breaks to \n and removes whitespace at the end of every line and before/after the whole text.
	 * Everything else (indentation, empty lines between verses, LRC timestamps) stays as sent. Null if nothing is left.
	 */
	public static function normalizeText(string $text): ?string
	{
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		$text = trim(preg_replace('/\h+$/mu', '', $text) ?? $text);
		return $text === '' ? null : $text;
	}

	/**
	 * Optional text field of an update endpoint: $current if the parameter wasn't sent, null if it was sent empty.
	 * Normalized like text().
	 */
	public static function optionalText(string $key, ?string $current): ?string
	{
		if (!self::has($key)) return $current;
		$value = self::input($key);
		if (is_array($value)) self::error("Parameter '$key' must be a string");
		return self::normalizeText((string)$value);
	}

	/**
	 * Whether the parameter was sent at all (an empty value counts). Update endpoints keep the current value of
	 * fields that weren't sent and clear optional fields that were sent empty.
	 * List fields sent as "key[]" arrive as "key" too.
	 */
	public static function has(string $key): bool
	{
		return self::input($key) !== null;
	}

	/**
	 * The imageID after an update: an uploaded "image" file, an existing "imageID", null if "removeImage" is set,
	 * otherwise $currentImageID. An uploaded file is stored right away, so callers must delete it again
	 * (ImageController::deleteIfUnused()) if saving fails, see the second return value.
	 *
	 * @return array{0: ?string, 1: bool} the imageID and whether it was uploaded with this request
	 */
	public static function updatedImageID(?string $currentImageID, bool $keepOriginal = false): array
	{
		$imageFile = self::file('image');
		if ($imageFile !== null) return [ImageController::insertImage($imageFile, $keepOriginal), true];

		$imageID = self::id('imageID');
		if ($imageID !== null) {
			if (!ImageController::idExists($imageID)) self::error("Image not found", 404);
			return [$imageID, false];
		}
		return [self::bool('removeImage', false) ? null : $currentImageID, false];
	}

	/**
	 * Uploaded file from $_FILES, null if none was sent. Instead of the file, the request may contain
	 * "<key>Upload=<uploadID>" of a completed chunked upload (see UploadController), e.g. audioUpload for audio.
	 * The result has the same format in both cases.
	 */
	public static function file(string $key, bool $required = false): ?array
	{
		$file = $_FILES[$key] ?? null;
		if ($file === null || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
			$uploadID = self::id($key . 'Upload');
			if ($uploadID !== null) return self::chunkedUpload($key, $uploadID);
			if ($required) self::error("Missing required file: $key");
			return null;
		}
		if ($file['error'] !== UPLOAD_ERR_OK) {
			$message = match ($file['error']) {
				UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "File '$key' is too large",
				UPLOAD_ERR_PARTIAL => "File '$key' was only partially uploaded",
				default => "Upload of '$key' failed (error code {$file['error']})",
			};
			self::error($message);
		}
		return $file;
	}

	/** Single ID, e.g. a labelID or imageID in the request body. */
	public static function id(string $key, bool $required = false): ?string
	{
		$value = self::input($key);
		if ($value === null || $value === '') {
			if ($required) self::error("Missing required parameter: $key");
			return null;
		}
		$value = is_string($value) ? trim($value) : $value;
		if (!Database::isValidID($value)) self::error("Parameter '$key' must be an ID");
		return Database::normalizeID($value);
	}

	private static function chunkedUpload(string $key, string $uploadID): array
	{
		$auth = self::requireLogin();
		// 410: components/api.js uploads the file again and repeats the request
		$upload = UploadController::get($uploadID, $auth['userID'])
			?? self::error("The upload of '$key' was not found or has expired, upload the file again", 410);
		$file = UploadController::file($upload);

		// Used up once the request succeeded. After an error it is kept (until it expires), so the client can send the
		// corrected request again without uploading the file again.
		register_shutdown_function(static function () use ($uploadID): void {
			if (http_response_code() < 400) UploadController::delete($uploadID);
		});
		return $file;
	}

	/** Accepts true/false, 1/0, yes/no, on/off. */
	public static function bool(string $key, ?bool $default = null): ?bool
	{
		$value = self::input($key);
		if ($value === null || $value === '') return $default;
		$bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
		if ($bool === null) self::error("Parameter '$key' must be a boolean");
		return $bool;
	}

	/**
	 * List of IDs. Accepts an array (ids[]=ab3xz9k&ids[]=qw7pl2m or a JSON array) or a comma separated string ("ab3xz9k,qw7pl2m").
	 * @return string[]
	 */
	public static function idList(string $key, bool $required = false): array
	{
		$value = self::input($key);
		if (is_string($value)) $value = $value === '' ? [] : explode(',', $value);
		if ($value === null) $value = [];
		if (!is_array($value)) $value = [$value];

		$ids = [];
		foreach ($value as $item) {
			$id = is_string($item) ? trim($item) : $item;
			if (!Database::isValidID($id)) self::error("Parameter '$key' must be a list of IDs");
			$ids[] = Database::normalizeID($id);
		}
		if ($ids === [] && $required) self::error("Missing required parameter: $key");
		return $ids;
	}

	/** Date in YYYY-MM-DD format. */
	public static function date(string $key, bool $required = false): ?string
	{
		$value = self::string($key, $required);
		if ($value === null) return null;
		$date = DateTime::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) self::error("Parameter '$key' must be a date in YYYY-MM-DD format");
		return $value;
	}

	/** Trimmed string, empty strings count as missing. */
	public static function string(string $key, bool $required = false): ?string
	{
		$value = self::input($key);
		if (is_array($value)) self::error("Parameter '$key' must be a string");
		$value = $value === null ? null : trim((string)$value);
		if ($value === '') $value = null;
		if ($value === null && $required) self::error("Missing required parameter: $key");
		return $value;
	}

	/**
	 * Validated sortBy, sortOrder, limit and offset for a controller's list/search methods.
	 * Spread the result into the call: SongController::getList(...Api::listOptions(SongController::class)).
	 *
	 * @param class-string<BaseController> $controller
	 * @return array{sortBy: ?string, sortOrder: string, limit: ?int, offset: ?int}
	 */
	public static function listOptions(string $controller, ?string $defaultSort = null, string $defaultOrder = "ASC", bool $allowForYou = false): array
	{
		$sortBy = self::string('sortBy') ?? $defaultSort;
		if ($sortBy !== null && strcasecmp($sortBy, self::FOR_YOU) === 0) {
			if (!$allowForYou) self::error("sortBy=" . self::FOR_YOU . " is only supported by the lists of songs, albums, artists and playlists");
			// Handled by forYou(). Gets here if the user turned the recommendations off: the default order instead.
			$sortBy = $defaultSort;
		}
		if ($sortBy !== null && !$controller::isValidSort($sortBy)) {
			self::error("Invalid sortBy parameter. Allowed: " . implode(", ", array_keys($controller::SORT_COLUMNS)));
		}

		$sortOrder = strtoupper(self::string('sortOrder') ?? $defaultOrder);
		if (!in_array($sortOrder, ["ASC", "DESC"], true)) self::error("Invalid sortOrder parameter. Must be 'asc' or 'desc'.");

		$limit = self::int('limit');
		$offset = self::int('offset');
		if ($limit !== null && $limit < 0 || $offset !== null && $offset < 0) self::error("limit and offset must not be negative");
		if ($limit === null && $offset !== null) self::error("Offset parameter provided without a limit.");

		return ["sortBy" => $sortBy, "sortOrder" => $sortOrder, "limit" => $limit, "offset" => $offset];
	}

	public static function int(string $key, bool $required = false): ?int
	{
		$value = self::input($key);
		if ($value === null || $value === '') {
			if ($required) self::error("Missing required parameter: $key");
			return null;
		}
		$int = filter_var($value, FILTER_VALIDATE_INT);
		if ($int === false) self::error("Parameter '$key' must be an integer");
		return $int;
	}

	/**
	 * For list endpoints with sortBy=forYou (the discover pages): the arguments of RecommendationController's
	 * forYou*() methods: userID, seed (keeps the random part of the order the same across pages) and limit/offset.
	 * Null for every other sort, and if the user turned the recommendations off (listOptions() then uses the default
	 * order).
	 * @return array{0: string, 1: string, 2: ?int, 3: ?int}|null
	 */
	public static function forYou(array $auth): ?array
	{
		if (strcasecmp(self::string('sortBy') ?? '', self::FOR_YOU) !== 0) return null;
		if (!RecommendationController::enabledFor($auth["userID"])) return null;

		$limit = self::int('limit');
		$offset = self::int('offset');
		if ($limit !== null && $limit < 0 || $offset !== null && $offset < 0) self::error("limit and offset must not be negative");
		$seed = self::string('seed') ?? date('Y-m-d');
		if (strlen($seed) > 64) self::error("seed must not be longer than 64 characters");
		return [$auth["userID"], $seed, $limit, $offset];
	}

	/** Positive limit for random endpoints, capped to keep queries cheap. */
	public static function randomLimit(int $default, int $max = 100): int
	{
		$limit = self::int('limit') ?? $default;
		if ($limit < 1) self::error("limit must be positive");
		return min($limit, $max);
	}
}
