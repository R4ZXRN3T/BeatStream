<?php

includeController(ControllerType::DATABASE);

/**
 * Chunked uploads, for files that are too large for a single request (reverse proxies limit the request size,
 * Cloudflare to 100 MB). components/api.js uses them automatically for large files:
 *
 *  1. POST /uploads {name, size}            -> {uploadID, chunkSize, chunks}
 *  2. PUT /uploads/{id}?index=N, raw body      chunk N = bytes [N * chunkSize, (N + 1) * chunkSize), in any order
 *                                              and in parallel. A failed chunk is simply sent again.
 *  3. The actual request (e.g. POST /songs) sends "<field>Upload=<uploadID>" instead of the file <field>,
 *     Api::file() then returns the assembled file like a normal upload.
 *
 * Every upload is a directory {DATA_DIR}/uploads/<uploadID>/ with the file (created with its final size, the chunks
 * are written at their offsets), meta.json and one marker file per received chunk in chunks/. An upload only belongs
 * to the user that created it. It is deleted after a request used it successfully, when the client cancels it, or
 * EXPIRY seconds after the last chunk arrived.
 */
final class UploadController
{
	/** Largest file that can be uploaded (2 GiB: about 30 minutes of 24 bit / 192 kHz stereo as WAV) */
	public const int|float MAX_SIZE = 2 * 1024 ** 3;
	/** Chunk size in MiB if BEATSTREAM_UPLOAD_CHUNK_SIZE is not set */
	private const int DEFAULT_CHUNK_SIZE_MIB = 32;
	/** Unfinished or unused uploads are deleted after a day without new chunks */
	private const int EXPIRY = 86400;
	/** Uploads a user may have at the same time, so nobody can fill the disk */
	private const int MAX_PER_USER = 10;

	/**
	 * Starts an upload of a file with $size bytes.
	 * @return array{uploadID: string, chunkSize: int, chunks: int}
	 * @throws InvalidArgumentException for an invalid name or size, or if the user has too many uploads
	 */
	public static function create(string $userID, string $name, int $size): array
	{
		// File name of the original, only used for its extension (see Converter::uploadAudio())
		$name = str_replace('\\', '/', $name)
				|> basename(...)
				|> (fn($x) => preg_replace('/[\x00-\x1F\x7F]/', '', $x))
				|> trim(...);
		if ($name === '' || strlen($name) > 255) throw new InvalidArgumentException("Invalid file name");
		if ($size < 1) throw new InvalidArgumentException("The file is empty");
		if ($size > self::MAX_SIZE) throw new InvalidArgumentException("The file is too large (at most " . self::MAX_SIZE / 1024 ** 3 . " GiB)");

		self::deleteExpired();
		$own = array_filter(self::all(), fn(array $meta) => $meta['userID'] === $userID);
		if (count($own) >= self::MAX_PER_USER) {
			throw new InvalidArgumentException("Too many unfinished uploads, try again later");
		}

		$root = self::root();
		if (!is_dir($root) && !mkdir($root, 0770, true) && !is_dir($root)) throw new RuntimeException("Can't create $root");
		do {
			$uploadID = Database::randomID();
		} while (!@mkdir("$root/$uploadID", 0770));

		$directory = "$root/$uploadID";
		$chunkSize = self::chunkSize();
		$meta = ['userID' => $userID, 'name' => $name, 'size' => $size, 'chunkSize' => $chunkSize, 'created' => time()];
		try {
			if (!mkdir("$directory/chunks", 0770)) throw new RuntimeException("Can't create the upload directory");
			// Full size right away (sparse), so chunks can be written in any order
			$handle = fopen("$directory/data", 'xb') ?: throw new RuntimeException("Can't create the upload file");
			$truncated = ftruncate($handle, $size);
			fclose($handle);
			if (!$truncated) throw new RuntimeException("Can't reserve $size bytes for the upload");
			file_put_contents("$directory/meta.json", json_encode($meta, JSON_THROW_ON_ERROR), LOCK_EX);
		} catch (Throwable $e) {
			self::deleteDirectory($directory);
			throw new RuntimeException($e);
		}

		return ['uploadID' => $uploadID, 'chunkSize' => $chunkSize, 'chunks' => self::chunkCount($meta)];
	}

	/**
	 * Deletes uploads without a new chunk for EXPIRY seconds (when an upload is started and by cleanupJob.php).
	 * @param bool $apply false: only count them
	 * @return int number of expired uploads
	 */
	public static function deleteExpired(bool $apply = true): int
	{
		$expired = 0;
		foreach (self::all() as $meta) {
			$directory = self::root() . '/' . $meta['uploadID'];
			$lastActivity = max($meta['created'], (int)@filemtime("$directory/chunks"));
			if ($lastActivity < time() - self::EXPIRY) {
				if ($apply) self::deleteDirectory($directory);
				$expired++;
			}
		}
		return $expired;
	}

	/** @return array[] metadata of every upload */
	private static function all(): array
	{
		$uploads = [];
		foreach (glob(self::root() . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
			$meta = self::meta(basename($directory));
			if ($meta !== null) {
				$uploads[] = $meta;
			} elseif ((int)@filemtime($directory) < time() - 3600) {
				self::deleteDirectory($directory); // creation was interrupted before meta.json was written
			}
		}
		return $uploads;
	}

	private static function root(): string
	{
		return $GLOBALS['DATA_DIR'] . '/uploads';
	}

	private static function meta(string $uploadID): ?array
	{
		if (!Database::isValidID($uploadID)) return null;
		$json = @file_get_contents(self::root() . "/$uploadID/meta.json");
		$meta = $json === false ? null : json_decode($json, true);
		return is_array($meta) ? ['uploadID' => $uploadID] + $meta : null;
	}

	private static function deleteDirectory(string $directory): void
	{
		if (!is_dir($directory)) return;
		foreach (glob("$directory/chunks/*") ?: [] as $marker) @unlink($marker);
		@rmdir("$directory/chunks");
		@unlink("$directory/data");
		@unlink("$directory/meta.json");
		@rmdir($directory);
	}

	/**
	 * Bytes per chunk: BEATSTREAM_UPLOAD_CHUNK_SIZE in MiB (1-512), default 32. Every chunk is one request, so it has
	 * to stay below the request size limit of a reverse proxy in front of BeatStream (Cloudflare: 100 MB) and below
	 * nginx' client_max_body_size (512m).
	 */
	public static function chunkSize(): int
	{
		$mib = (int)(getenv('BEATSTREAM_UPLOAD_CHUNK_SIZE') ?: self::DEFAULT_CHUNK_SIZE_MIB);
		return max(1, min(512, $mib)) * 1024 * 1024;
	}

	// ---------------------------------------------------------------------------------------------------------- helpers

	private static function chunkCount(array $meta): int
	{
		return intdiv($meta['size'] + $meta['chunkSize'] - 1, $meta['chunkSize']);
	}

	/**
	 * The upload's metadata, null if it doesn't exist or belongs to another user.
	 * @return array{uploadID: string, userID: string, name: string, size: int, chunkSize: int, created: int}|null
	 */
	public static function get(string $uploadID, string $userID): ?array
	{
		$meta = self::meta($uploadID);
		return $meta !== null && $meta['userID'] === $userID ? $meta : null;
	}

	/**
	 * Writes chunk $index from $input (exactly the chunk's length, see create()).
	 * @param resource $input e.g. php://input
	 * @param int|null $length Content-Length of the request, checked before reading if known
	 * @return array{index: int, received: int, chunks: int, complete: bool}
	 * @throws InvalidArgumentException for an invalid index or a chunk with the wrong length
	 */
	public static function writeChunk(array $meta, int $index, $input, ?int $length = null): array
	{
		$chunks = self::chunkCount($meta);
		if ($index < 0 || $index >= $chunks) throw new InvalidArgumentException("index must be between 0 and " . ($chunks - 1));

		$offset = $index * $meta['chunkSize'];
		$expected = min($meta['chunkSize'], $meta['size'] - $offset);
		if ($length !== null && $length !== $expected) {
			throw new InvalidArgumentException("Chunk $index must be $expected bytes, got $length");
		}

		$directory = self::root() . '/' . $meta['uploadID'];
		// Chunks of the same upload may arrive in parallel, each request only writes its own byte range
		$handle = fopen("$directory/data", 'r+b') ?: throw new RuntimeException("Can't open the upload file");
		try {
			fseek($handle, $offset);
			$written = stream_copy_to_stream($input, $handle, $expected);
			$tooLong = $written === $expected && fread($input, 1) !== '';
		} finally {
			fclose($handle);
		}
		if ($written !== $expected || $tooLong) {
			throw new InvalidArgumentException("Chunk $index must be $expected bytes, " . ($tooLong ? "got more" : "got " . (int)$written));
		}

		// Only now the chunk counts as received, an interrupted chunk is simply sent again
		touch("$directory/chunks/$index");
		$received = self::receivedCount($meta['uploadID']);
		return ['index' => $index, 'received' => $received, 'chunks' => $chunks, 'complete' => $received === $chunks];
	}

	private static function receivedCount(string $uploadID): int
	{
		return count(glob(self::root() . "/$uploadID/chunks/*") ?: []);
	}

	/**
	 * The assembled file in the format of a $_FILES entry, for Api::file().
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
	 * @throws InvalidArgumentException if chunks are missing
	 */
	public static function file(array $meta): array
	{
		$missing = self::chunkCount($meta) - self::receivedCount($meta['uploadID']);
		if ($missing > 0) throw new InvalidArgumentException("Upload {$meta['uploadID']} is not complete, $missing chunk(s) are missing");

		return [
			'name' => $meta['name'],
			'type' => 'application/octet-stream',
			'tmp_name' => self::root() . '/' . $meta['uploadID'] . '/data',
			'error' => UPLOAD_ERR_OK,
			'size' => $meta['size'],
		];
	}

	public static function delete(string $uploadID): void
	{
		if (Database::isValidID($uploadID)) self::deleteDirectory(self::root() . '/' . $uploadID);
	}
}
