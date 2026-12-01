<?php

/**
 * The formats every uploaded song is stored in (see Converter). Values are used in the API (?format=...).
 */
enum AudioFormat: string
{
	/** FLAC in the original bit depth and sample rate. */
	case FLAC_MAX = 'flac-max';
	/** FLAC at 16 bit / 44.1 kHz at most. Same file as FLAC_MAX if the original is not above that. */
	case FLAC_NORMAL = 'flac-normal';
	case OPUS_HIGH = 'opus-high';
	case OPUS_MEDIUM = 'opus-medium';
	case OPUS_LOW = 'opus-low';

	/** Old format names (before FLAC Normal and the Opus qualities existed), still accepted by the API. */
	private const array ALIASES = ['flac' => self::FLAC_MAX, 'opus' => self::OPUS_HIGH];

	/** Case-insensitive, accepts the ALIASES. */
	public static function fromName(string $name): ?self
	{
		$name = strtolower(trim($name));
		return self::tryFrom($name) ?? self::ALIASES[$name] ?? null;
	}

	public function label(): string
	{
		return match ($this) {
			self::FLAC_MAX => 'FLAC Max',
			self::FLAC_NORMAL => 'FLAC Normal (16 bit / 44.1 kHz)',
			self::OPUS_HIGH => 'Opus High (' . $this->opusBitrate() . ' kbps)',
			self::OPUS_MEDIUM => 'Opus Medium (' . $this->opusBitrate() . ' kbps)',
			self::OPUS_LOW => 'Opus Low (' . $this->opusBitrate() . ' kbps)',
		};
	}

	/** Target bitrate in kbps (VBR), null for FLAC. */
	public function opusBitrate(): ?int
	{
		return match ($this) {
			self::OPUS_HIGH => 128,
			self::OPUS_MEDIUM => 80,
			self::OPUS_LOW => 32,
			default => null,
		};
	}

	public function extension(): string
	{
		return $this->isLossless() ? 'flac' : 'opus';
	}

	public function isLossless(): bool
	{
		return $this === self::FLAC_MAX || $this === self::FLAC_NORMAL;
	}

	public function mimeType(): string
	{
		return $this->isLossless() ? 'audio/flac' : 'audio/ogg; codecs=opus';
	}

	/**
	 * Directory below audio/ in which files of this format are stored.
	 * FLAC Max and Opus High keep the directories from before the other formats existed.
	 */
	public function directory(): string
	{
		return match ($this) {
			self::FLAC_MAX => 'flac',
			self::OPUS_HIGH => 'opus',
			default => $this->value,
		};
	}

	/** Column of the audio table holding the file name. */
	public function column(): string
	{
		return match ($this) {
			self::FLAC_MAX => 'flacFilename',
			self::FLAC_NORMAL => 'flacNormalFilename',
			self::OPUS_HIGH => 'opusFilename',
			self::OPUS_MEDIUM => 'opusMediumFilename',
			self::OPUS_LOW => 'opusLowFilename',
		};
	}

	/**
	 * Formats to deliver instead, best match first, if a file is missing. Lossless requests never get a lossy file.
	 * @return self[]
	 */
	public function fallbacks(): array
	{
		return match ($this) {
			self::FLAC_MAX => [],
			self::FLAC_NORMAL => [self::FLAC_MAX],
			self::OPUS_HIGH => [self::OPUS_MEDIUM, self::OPUS_LOW, self::FLAC_NORMAL, self::FLAC_MAX],
			self::OPUS_MEDIUM => [self::OPUS_HIGH, self::OPUS_LOW, self::FLAC_NORMAL, self::FLAC_MAX],
			self::OPUS_LOW => [self::OPUS_MEDIUM, self::OPUS_HIGH, self::FLAC_NORMAL, self::FLAC_MAX],
		};
	}
}

readonly class Audio implements JsonSerializable
{
	/**
	 * @param array<string, ?string> $fileNames AudioFormat value => file name, missing formats may be omitted
	 */
	public function __construct(
		private string $audioID,
		private ?int   $bitDepth,
		private ?int   $sampleRate,
		private array  $fileNames
	)
	{
	}

	/** Builds the object from a row of the audio table. */
	public static function fromRow(array $row): self
	{
		$fileNames = [];
		foreach (AudioFormat::cases() as $format) $fileNames[$format->value] = $row[$format->column()] ?? null;

		return new self(
			(string)$row['audioID'],
			$row['bitDepth'] === null ? null : (int)$row['bitDepth'],
			$row['sampleRate'] === null ? null : (int)$row['sampleRate'],
			$fileNames
		);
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

	/**
	 * The format that is actually delivered for a request of $format, see AudioFormat::fallbacks().
	 */
	public function resolveFormat(AudioFormat $format): ?AudioFormat
	{
		foreach ([$format, ...$format->fallbacks()] as $candidate) {
			$stored = $this->storedFormat($candidate);
			if ($stored !== null) return $stored;
		}
		return null;
	}

	/**
	 * The format whose file is delivered for $format without losing quality: the format itself, or FLAC Max for
	 * FLAC Normal when the original is not above 16 bit / 44.1 kHz. Null if neither file exists.
	 */
	public function storedFormat(AudioFormat $format): ?AudioFormat
	{
		if ($this->getFileName($format) !== null) return $format;
		if ($format === AudioFormat::FLAC_NORMAL && $this->getFileName(AudioFormat::FLAC_MAX) !== null) return AudioFormat::FLAC_MAX;
		return null;
	}

	/** File name stored for exactly this format, null if there is none. */
	public function getFileName(AudioFormat $format): ?string
	{
		$name = $this->fileNames[$format->value] ?? null;
		return $name === null || $name === '' ? null : $name;
	}

	/** File names are intentionally not exposed, clients fetch files through /audio/{id}. */
	public function jsonSerialize(): array
	{
		return [
			'audioID' => $this->audioID,
			'bitDepth' => $this->bitDepth,
			'sampleRate' => $this->sampleRate,
			// Formats that can be delivered without falling back to another quality
			'formats' => array_filter(AudioFormat::cases(), fn(AudioFormat $f) => $this->storedFormat($f) !== null)
					|> (fn($x) => array_map(fn(AudioFormat $f) => $f->value, $x))
					|> array_values(...),
		];
	}
}

/**
 * Loudness and waveform of an audio (columns loudness, samplePeak and waveform of the audio table), measured by
 * Converter::analyze(). Used by the player for volume normalization and the waveform seek bar.
 */
readonly class AudioAnalysis implements JsonSerializable
{
	/**
	 * @param ?float $loudness integrated loudness in LUFS (EBU R128), null if it could not be measured
	 * @param ?float $samplePeak highest sample in dBFS
	 * @param int[] $waveform values 0..100, see Converter::WAVEFORM_BINS
	 */
	public function __construct(
		private string $audioID,
		private ?float $loudness,
		private ?float $samplePeak,
		private array  $waveform
	)
	{
	}

	/** From a row of the audio table, null if the audio was not analyzed yet (waveform is NULL). */
	public static function fromRow(array $row): ?self
	{
		if (($row['waveform'] ?? null) === null) return null;
		$waveform = json_decode((string)$row['waveform'], true);

		return new self(
			(string)$row['audioID'],
			$row['loudness'] === null ? null : (float)$row['loudness'],
			$row['samplePeak'] === null ? null : (float)$row['samplePeak'],
			is_array($waveform) ? array_map(intval(...), array_values($waveform)) : []
		);
	}

	public function getAudioID(): string
	{
		return $this->audioID;
	}

	public function getLoudness(): ?float
	{
		return $this->loudness;
	}

	public function getSamplePeak(): ?float
	{
		return $this->samplePeak;
	}

	/** @return int[] */
	public function getWaveform(): array
	{
		return $this->waveform;
	}

	public function jsonSerialize(): array
	{
		return [
			'audioID' => $this->audioID,
			'loudness' => $this->loudness === null ? null : round($this->loudness, 1),
			'samplePeak' => $this->samplePeak === null ? null : round($this->samplePeak, 1),
			'waveform' => $this->waveform,
		];
	}
}
