<?php

enum ImageSize: string
{
	case LARGE = 'large';
	case THUMBNAIL = 'thumbnail';
	case ORIGINAL = 'original';
	case JPEG = 'jpeg';

	public function mimeType(): string
	{
		return match ($this) {
			self::LARGE, self::THUMBNAIL => 'image/webp',
			self::ORIGINAL => 'image/png',
			self::JPEG => 'image/jpeg',
		};
	}

	/** Directory below images/ in which files of this size are stored. */
	public function directory(): string
	{
		return $this->value;
	}
}

readonly class Image
{
	public function __construct(
		private string  $imageID,
		private string  $pHash,
		private string  $sha256Hash,
		private ?string $largeName,
		private ?string $thumbnailName,
		private ?string $originalImageName,
		private ?string $jpegImageName
	)
	{
	}

	public function getImageID(): string
	{
		return $this->imageID;
	}

	public function getPHash(): string
	{
		return $this->pHash;
	}

	public function getSha256Hash(): string
	{
		return $this->sha256Hash;
	}

	public function getFileName(ImageSize $size): ?string
	{
		return match ($size) {
			ImageSize::LARGE => $this->largeName,
			ImageSize::THUMBNAIL => $this->thumbnailName,
			ImageSize::ORIGINAL => $this->originalImageName,
			ImageSize::JPEG => $this->jpegImageName,
		};
	}
}
