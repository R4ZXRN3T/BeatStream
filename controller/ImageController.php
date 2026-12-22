<?php

includeController(ControllerType::DATABASE);
includeObject(ObjectType::IMAGE);

class ImageController
{
	private const int LARGE_SIZE = 640;
	private const int THUMBNAIL_SIZE = 80;
	private const int ORIGINAL_MAX_SIZE = 9000;
	private const int JPEG_MAX_SIZE = 640;
	private const int WEBP_QUALITY = 80;
	private const int JPEG_QUALITY = 90;
	/**
	 * Lossless original. Adaptive row filtering ("all") matters far more than the zlib level: on real covers level 2
	 * with filtering is as fast as libvips' default (level 6, no filtering) and ~8% smaller, higher levels gain <2%.
	 */
	private const string PNG_OPTIONS = 'compression=2,filter=all';

	/** Every table that references image.imageID. */
	private const array REFERENCING_TABLES = ['song', 'album', 'users', 'playlist', 'artist', 'label'];

	public static function idExists(string $imageID): bool
	{
		return Database::fetchOne("SELECT 1 FROM image WHERE imageID = ? LIMIT 1", [$imageID]) !== null;
	}

	/**
	 * Stores an uploaded image ($_FILES entry) and returns its imageID.
	 * If a byte-identical image already exists, its ID is returned instead of storing a duplicate.
	 *
	 * @param bool $keepOriginal also store a lossless PNG (max 9000x9000), used for song and album covers
	 * @throws InvalidArgumentException if the upload is missing or not a readable image
	 * @throws RuntimeException if libvips is missing or processing fails
	 */
	public static function insertImage(array $file, bool $keepOriginal = false): string
	{
		if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file($file['tmp_name'] ?? '')) {
			throw new InvalidArgumentException("No image file provided or upload error");
		}

		$sha256 = hash_file('sha256', $file['tmp_name']);
		$existing = Database::fetchOne("SELECT imageID, originalImageName FROM image WHERE sha256Hash = ? LIMIT 1", [$sha256]);
		if ($existing !== null && (!$keepOriginal || $existing['originalImageName'] !== null)) {
			return (string)$existing['imageID'];
		}

		$baseName = randomHex(12);
		$names = [
			'large' => $baseName . '.webp',
			'thumbnail' => $baseName . '.webp',
			'original' => $keepOriginal ? $baseName . '.png' : null,
			'jpeg' => $baseName . '.jpg',
		];
		$paths = [
			'large' => self::prepareDirectory(ImageSize::LARGE) . $names['large'],
			'thumbnail' => self::prepareDirectory(ImageSize::THUMBNAIL) . $names['thumbnail'],
			'original' => $keepOriginal ? self::prepareDirectory(ImageSize::ORIGINAL) . $names['original'] : null,
			'jpeg' => self::prepareDirectory(ImageSize::JPEG) . $names['jpeg'],
		];

		// Intermediate image in libvips' uncompressed native format, so the input only has to be decoded once
		// for all 640px outputs. thumbnail auto-rotates (EXIF), takes the first frame of animated images and
		// --export-profile converts everything (CMYK, embedded ICC profiles, ...) to sRGB.
		$intermediate = sys_get_temp_dir() . '/beatstream-' . $baseName . '.v';
		$hashFile = sys_get_temp_dir() . '/beatstream-' . $baseName . '.ppm';
		$written = [];
		$imageID = null;
		$originalJob = null;
		try {
			// The PNG original is by far the slowest output (lossless compression of up to 9000x9000 pixels). It only
			// depends on the upload, so it runs in the background while the other outputs are created.
			// Unlike the web sizes it is not converted to sRGB: grayscale stays single channel (a third of the size) and an
			// embedded ICC profile (Display P3, Adobe RGB, ...) is kept instead of losing colours. CMYK still becomes RGB.
			if ($keepOriginal) {
				$written[] = $paths['original'];
				$originalJob = self::startVips(['thumbnail', $file['tmp_name'], $paths['original'] . '[' . self::PNG_OPTIONS . ',keep=icc]', (string)self::ORIGINAL_MAX_SIZE, '--size', 'down'], untrustedInput: true);
			}

			try {
				self::vips(['thumbnail', $file['tmp_name'], $intermediate, (string)self::LARGE_SIZE, '--size', 'down', '--export-profile', 'srgb'], untrustedInput: true);
			} catch (VipsException $e) {
				throw new InvalidArgumentException("Invalid image file: " . $e->getMessage(), 0, $e);
			}

			// keep=none strips metadata (EXIF, ICC, XMP), background is used to flatten transparency where the format has no alpha
			$written[] = $paths['large'];
			self::vips(['copy', $intermediate, $paths['large'] . '[Q=' . self::WEBP_QUALITY . ',keep=none]']);
			$written[] = $paths['thumbnail'];
			self::vips(['thumbnail', $intermediate, $paths['thumbnail'] . '[Q=' . self::WEBP_QUALITY . ',keep=none]', (string)self::THUMBNAIL_SIZE, '--size', 'down']);
			$written[] = $paths['jpeg'];
			// The intermediate already is at most JPEG_MAX_SIZE (= LARGE_SIZE), so it is only converted
			self::vips(['copy', $intermediate, $paths['jpeg'] . '[Q=' . self::JPEG_QUALITY . ',keep=none,background=255]']);

			$pHash = self::differenceHash($intermediate, $hashFile);

			if ($originalJob !== null) {
				$job = $originalJob;
				$originalJob = null;
				self::waitVips($job);
			}

			if ($existing !== null) {
				// Same image was stored before without an original, upgrade the existing row instead of duplicating it.
				$old = self::getImage((string)$existing['imageID']);
				Database::execute(
					"UPDATE image SET largeName = ?, thumbnailName = ?, originalImageName = ?, jpegImageName = ? WHERE imageID = ?",
					[$names['large'], $names['thumbnail'], $names['original'], $names['jpeg'], $old->getImageID()]
				);
				Database::afterCommit(fn() => self::deleteFiles($old));
				$imageID = $old->getImageID();
			} else {
				$newImageID = Database::generateID('image', 'imageID');
				Database::execute(
					"INSERT INTO image (imageID, pHash, sha256Hash, largeName, thumbnailName, originalImageName, jpegImageName) VALUES (?, ?, ?, ?, ?, ?, ?)",
					[$newImageID, $pHash, $sha256, $names['large'], $names['thumbnail'], $names['original'], $names['jpeg']]
				);
				$imageID = $newImageID;
			}
		} catch (VipsException $e) {
			throw new RuntimeException("Could not process the image: " . $e->getMessage(), 0, $e);
		} finally {
			// Something else failed first: stop the background job before its output file is cleaned up
			if ($originalJob !== null) {
				proc_terminate($originalJob['process']);
				try {
					self::waitVips($originalJob);
				} catch (RuntimeException) {
				}
			}
			if (is_file($intermediate)) unlink($intermediate);
			if (is_file($hashFile)) unlink($hashFile);
			// Don't leave files behind if anything failed
			if ($imageID === null) foreach ($written as $path) if (is_file($path)) unlink($path);
		}
		return $imageID;
	}

	private static function prepareDirectory(ImageSize $size): string
	{
		$directory = self::directory($size);
		if (!is_dir($directory)) mkdir($directory, 0777, true);
		return $directory;
	}

	private static function directory(ImageSize $size): string
	{
		return $GLOBALS['DATA_DIR'] . "/images/" . $size->directory() . "/";
	}

	/**
	 * Starts the libvips CLI in the background, finish it with waitVips().
	 *
	 * @param bool $untrustedInput block loaders libvips does not consider safe for untrusted files (ImageMagick, SVG,
	 *                             PDF, RAW, its own .v format, ...). Must be set when reading uploads.
	 * @return array{process: resource, errors: resource, operation: string}
	 * @throws RuntimeException if the vips command is not available
	 */
	private static function startVips(array $arguments, bool $untrustedInput = false): array
	{
		$environment = getenv();
		if ($untrustedInput) $environment['VIPS_BLOCK_UNTRUSTED'] = '1';
		else unset($environment['VIPS_BLOCK_UNTRUSTED']);

		// stderr goes to a temporary file instead of a pipe, so a background process can never block on a full pipe
		$errors = tmpfile();
		$process = @proc_open(['vips', ...$arguments], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => $errors], $pipes, null, $environment);
		if ($process === false) {
			fclose($errors);
			throw new RuntimeException("libvips (vips command) is not available: " . (error_get_last()['message'] ?? 'unknown error'));
		}
		return ['process' => $process, 'errors' => $errors, 'operation' => (string)$arguments[0]];
	}

	/**
	 * Runs the libvips CLI (`vips <arguments...>`, e.g. ['thumbnail', $in, $out, '640']) without a shell and waits for it.
	 *
	 * @throws VipsException if the operation fails
	 * @throws RuntimeException if the vips command is not available
	 */
	private static function vips(array $arguments, bool $untrustedInput = false): void
	{
		self::waitVips(self::startVips($arguments, $untrustedInput));
	}

	/**
	 * Waits for a process started by startVips().
	 *
	 * @param array{process: resource, errors: resource, operation: string} $job
	 * @throws VipsException if the operation failed
	 */
	private static function waitVips(array $job): void
	{
		$exitCode = proc_close($job['process']);
		rewind($job['errors']);
		$errors = (string)stream_get_contents($job['errors']);
		fclose($job['errors']);

		if ($exitCode !== 0) {
			// Drop warnings (e.g. optional modules failing to load), keep the actual error
			$lines = array_filter(explode("\n", $errors), fn($line) => trim($line) !== '' && !str_contains($line, 'VIPS-WARNING'));
			throw new VipsException(trim(implode("\n", $lines)) ?: "vips {$job['operation']} failed");
		}
	}

	/**
	 * 64 bit difference hash (dHash) as 16 hex characters. Visually similar images have a small Hamming distance.
	 *
	 * @param string $source path of the sRGB intermediate image
	 * @param string $tmpFile scratch path ending in .ppm
	 * @throws VipsException
	 */
	private static function differenceHash(string $source, string $tmpFile): string
	{
		// 9x8 pixels, transparency flattened onto white. Saved as binary PPM (RGB) or PGM (grayscale input).
		self::vips(['thumbnail', $source, $tmpFile . '[background=255]', '9', '--height', '8', '--size', 'force']);
		$data = (string)file_get_contents($tmpFile);

		$bands = str_starts_with($data, 'P5') ? 1 : 3;
		$raw = substr($data, -72 * $bands); // pixel data follows the text header
		if (strlen($raw) !== 72 * $bands) throw new VipsException("Unexpected hash image size");

		$pixels = [];
		for ($i = 0; $i < 72; $i++) {
			$pixels[] = $bands === 1
				? ord($raw[$i])
				// Rec. 709 luma
				: 0.2126 * ord($raw[$i * 3]) + 0.7152 * ord($raw[$i * 3 + 1]) + 0.0722 * ord($raw[$i * 3 + 2]);
		}

		$hash = "";
		for ($row = 0; $row < 8; $row++) {
			$byte = 0;
			for ($column = 0; $column < 8; $column++) {
				$byte = ($byte << 1) | ($pixels[$row * 9 + $column] < $pixels[$row * 9 + $column + 1] ? 1 : 0);
			}
			$hash .= sprintf("%02x", $byte);
		}
		return $hash;
	}

	public static function getImage(string $imageID): ?Image
	{
		$row = Database::fetchOne("SELECT * FROM image WHERE imageID = ?", [$imageID]);
		if ($row === null) return null;

		return new Image(
			(string)$row['imageID'], $row['pHash'], $row['sha256Hash'],
			$row['largeName'], $row['thumbnailName'], $row['originalImageName'], $row['jpegImageName']
		);
	}

	private static function deleteFiles(Image $image): void
	{
		foreach (ImageSize::cases() as $size) {
			$path = self::getFilePath($image, $size);
			if ($path !== null && is_file($path)) unlink($path);
		}
	}

	public static function getFilePath(Image $image, ImageSize $size): ?string
	{
		$fileName = $image->getFileName($size);
		if ($fileName === null || $fileName === '') return null;
		return self::directory($size) . basename($fileName);
	}

	/**
	 * Deletes the image (row and files) if no song, album, user, playlist, artist or label references it anymore.
	 * File deletion is deferred until the surrounding transaction commits.
	 */
	public static function deleteIfUnused(?string $imageID): bool
	{
		if ($imageID === null) return false;

		if (array_any(self::REFERENCING_TABLES, fn($table) => Database::fetchOne("SELECT 1 FROM $table WHERE imageID = ? LIMIT 1", [$imageID]) !== null)) {
			return false;
		}

		$image = self::getImage($imageID);
		if ($image === null) return false;

		Database::execute("DELETE FROM image WHERE imageID = ?", [$imageID]);
		Database::afterCommit(fn() => self::deleteFiles($image));
		return true;
	}

	/**
	 * Number of differing bits between two pHashes, 0 means (visually) identical.
	 */
	public static function hashDistance(string $hash1, string $hash2): int
	{
		$distance = 0;
		foreach (str_split(hex2bin($hash1) ^ hex2bin($hash2)) as $char) {
			$distance += $char
					|> ord(...)
					|> decbin(...)
					|> (fn($x) => substr_count($x, "1"));
		}
		return $distance;
	}
}

/** A failed libvips CLI call. */
class VipsException extends RuntimeException
{
}
