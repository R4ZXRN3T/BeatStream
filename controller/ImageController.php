<?php

includeController(ControllerType::DATABASE);
includeObject(ObjectType::IMAGE);

class ImageController
{
	private const LARGE_SIZE = 640;
	private const THUMBNAIL_SIZE = 80;
	private const ORIGINAL_MAX_SIZE = 9000;
	private const JPEG_MAX_SIZE = 640;
	private const WEBP_QUALITY = 80;
	private const JPEG_QUALITY = 90;

	/** Every table that references image.imageID. */
	private const REFERENCING_TABLES = ['song', 'album', 'user', 'playlist', 'artist', 'label'];

	public static function idExists(string $imageID): bool
	{
		return Database::fetchOne("SELECT 1 FROM image WHERE imageID = ? LIMIT 1", [$imageID]) !== null;
	}

	/**
	 * Stores an uploaded image ($_FILES entry) and returns its imageID.
	 * If a byte-identical image already exists, its ID is returned instead of storing a duplicate.
	 *
	 * @param bool $keepOriginal also store a lossless PNG (max 3000x3000), used for song and album covers
	 * @throws InvalidArgumentException if the upload is missing or not a readable image
	 */
	public static function insertImage(array $file, bool $keepOriginal = false): string
	{
		if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file($file['tmp_name'] ?? '')) {
			throw new InvalidArgumentException("No image file provided or upload error");
		}
		if (!extension_loaded('imagick')) throw new RuntimeException("ImageMagick extension not available");

		$sha256 = hash_file('sha256', $file['tmp_name']);
		$existing = Database::fetchOne("SELECT imageID, originalImageName FROM image WHERE sha256Hash = ? LIMIT 1", [$sha256]);
		if ($existing !== null && (!$keepOriginal || $existing['originalImageName'] !== null)) {
			return (string)$existing['imageID'];
		}

		try {
			$imagick = new Imagick();
			$imagick->readImage($file['tmp_name'] . '[0]'); // first frame only for animated images
		} catch (ImagickException $e) {
			throw new InvalidArgumentException("Invalid image file: " . $e->getMessage());
		}

		$written = [];
		$imageID = null;
		try {
			if (method_exists($imagick, 'autoOrient')) $imagick->autoOrient();
			$imagick->transformImageColorspace(Imagick::COLORSPACE_SRGB);
			$imagick->stripImage();

			$baseName = randomHex(12);
			$names = [
				'large' => $baseName . '.webp',
				'thumbnail' => $baseName . '.webp',
				'original' => $keepOriginal ? $baseName . '.png' : null,
				'jpeg' => $baseName . '.jpg',
			];

			$written[] = self::writeResized($imagick, ImageSize::LARGE, $names['large'], self::LARGE_SIZE, 'webp', self::WEBP_QUALITY);
			$written[] = self::writeResized($imagick, ImageSize::THUMBNAIL, $names['thumbnail'], self::THUMBNAIL_SIZE, 'webp', self::WEBP_QUALITY);
			$written[] = self::writeResized($imagick, ImageSize::JPEG, $names['jpeg'], self::JPEG_MAX_SIZE, 'jpeg', self::JPEG_QUALITY);
			if ($keepOriginal) $written[] = self::writeResized($imagick, ImageSize::ORIGINAL, $names['original'], self::ORIGINAL_MAX_SIZE, 'png');

			$pHash = self::differenceHash($imagick);
			$imagick->clear();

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
		} catch (ImagickException $e) {
			throw new RuntimeException("Could not process the image: " . $e->getMessage(), 0, $e);
		} finally {
			// Don't leave files behind if anything failed
			if ($imageID === null) foreach ($written as $path) if (is_file($path)) unlink($path);
		}
		return $imageID;
	}

	/**
	 * @throws ImagickException
	 */
	private static function writeResized(Imagick $source, ImageSize $size, string $fileName, int $maxSize, string $format, ?int $quality = null): string
	{
		$directory = self::directory($size);
		if (!is_dir($directory)) mkdir($directory, 0777, true);

		$image = clone $source;
		if ($image->getImageWidth() > $maxSize || $image->getImageHeight() > $maxSize) {
			$image->resizeImage($maxSize, $maxSize, Imagick::FILTER_LANCZOS, 1, true);
		}

		if ($format === 'jpeg') {
			// JPEG has no alpha channel, flatten onto white
			$image->setImageBackgroundColor('white');
			$image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
		}

		$image->setImageFormat($format);
		if ($quality !== null) $image->setImageCompressionQuality($quality);

		$path = $directory . $fileName;
		$image->writeImage($path);
		$image->clear();
		return $path;
	}

	private static function directory(ImageSize $size): string
	{
		return $GLOBALS['PROJECT_ROOT_DIR'] . "/images/" . $size->directory() . "/";
	}

	/**
	 * 64 bit difference hash (dHash) as 16 hex characters. Visually similar images have a small Hamming distance.
	 * @throws ImagickException
	 */
	private static function differenceHash(Imagick $source): string
	{
		$image = clone $source;
		$image->setImageBackgroundColor('white');
		$image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
		$image->transformImageColorspace(Imagick::COLORSPACE_GRAY);
		$image->resizeImage(9, 8, Imagick::FILTER_LANCZOS, 1);
		$pixels = $image->exportImagePixels(0, 0, 9, 8, "I", Imagick::PIXEL_CHAR);
		$image->clear();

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

		foreach (self::REFERENCING_TABLES as $table) {
			if (Database::fetchOne("SELECT 1 FROM `$table` WHERE imageID = ? LIMIT 1", [$imageID]) !== null) return false;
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
			$distance += substr_count(decbin(ord($char)), "1");
		}
		return $distance;
	}
}
