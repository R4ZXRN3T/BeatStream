<?php

enum AudioFormat: string
{
	case FLAC = 'flac';
	case OPUS = 'opus';

	public function mimeType(): string
	{
		return match ($this) {
			self::FLAC => 'audio/flac',
			self::OPUS => 'audio/ogg; codecs=opus',
		};
	}

	/** Directory below audio/ in which files of this format are stored. */
	public function directory(): string
	{
		return $this->value;
	}
}

readonly class Audio implements JsonSerializable
{
	public function __construct(
		private string  $audioID,
		private ?int    $bitDepth,
		private ?int    $sampleRate,
		private ?string $flacFilename,
		private ?string $opusFilename
	)
	{
	}

	public function getAudioID(): string
	{
		return $this->audioID;
	}

	public function getBitDepth(): ?int
	{
		return $this->bitDepth;
	}

	public function getSampleRate(): ?int
	{
		return $this->sampleRate;
	}

	/** File names are intentionally not exposed, clients fetch files through /audio/{id}. */
	public function jsonSerialize(): array
	{
		return [
			'audioID' => $this->audioID,
			'bitDepth' => $this->bitDepth,
			'sampleRate' => $this->sampleRate,
			'formats' => array_values(array_map(
				fn(AudioFormat $f) => $f->value,
				array_filter(AudioFormat::cases(), fn(AudioFormat $f) => $this->getFileName($f) !== null)
			)),
		];
	}

	public function getFileName(AudioFormat $format): ?string
	{
		return match ($format) {
			AudioFormat::FLAC => $this->flacFilename,
			AudioFormat::OPUS => $this->opusFilename,
		};
	}
}
