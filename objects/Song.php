<?php

readonly class Song implements JsonSerializable
{
	private ?DateTime $releaseDate;

	/**
	 * @param string[] $artists display names, same order as $artistIDs
	 * @param string[] $artistIDs
	 */
	public function __construct(
		private string  $songID,
		private string  $title,
		private array   $artists,
		private array   $artistIDs,
		private ?string $genre,
		?string         $releaseDate,
		private int     $songLength,
		private ?string $audioID,
		private ?string $imageID,
		private ?string $isrc = null,
		private ?string $lyricsID = null,
		private int     $playcount = 0,
		private ?int    $bitDepth = null,
		private ?int    $sampleRate = null
	)
	{
		$this->releaseDate = $releaseDate ? (date_create($releaseDate) ?: null) : null;
	}

	public function getSongID(): string
	{
		return $this->songID;
	}

	public function getTitle(): string
	{
		return $this->title;
	}

	public function getArtists(): array
	{
		return $this->artists;
	}

	public function getArtistIDs(): array
	{
		return $this->artistIDs;
	}

	public function getGenre(): ?string
	{
		return $this->genre;
	}

	public function getReleaseDate(): ?DateTime
	{
		return $this->releaseDate;
	}

	public function getSongLength(): int
	{
		return $this->songLength;
	}

	public function getFormattedDuration(): string
	{
		$seconds = intdiv($this->songLength, 1000);
		$hours = intdiv($seconds, 3600);
		$minutes = intdiv($seconds % 3600, 60);
		$remainingSeconds = $seconds % 60;

		return $hours >= 1 ? sprintf("%d:%02d:%02d", $hours, $minutes, $remainingSeconds) : sprintf("%d:%02d", $minutes, $remainingSeconds);
	}

	public function getAudioID(): ?string
	{
		return $this->audioID;
	}

	public function getImageID(): ?string
	{
		return $this->imageID;
	}

	public function getIsrc(): ?string
	{
		return $this->isrc;
	}

	/** ID of the lyrics text (see LyricsController), null if the song has none. */
	public function getLyricsID(): ?string
	{
		return $this->lyricsID;
	}

	/** Number of plays, counted from the plays table (see PlayController). */
	public function getPlaycount(): int
	{
		return $this->playcount;
	}

	/** Bit depth of the song's audio (null if unknown), 24 or more counts as hi-res. */
	public function getBitDepth(): ?int
	{
		return $this->bitDepth;
	}

	/** Sample rate of the song's audio in Hz, null if unknown. */
	public function getSampleRate(): ?int
	{
		return $this->sampleRate;
	}

	public function jsonSerialize(): array
	{
		return [
			'songID' => $this->songID,
			'title' => $this->title,
			'artists' => $this->artists,
			'artistIDs' => $this->artistIDs,
			'genre' => $this->genre,
			'releaseDate' => $this->releaseDate?->format('Y-m-d'),
			'songLength' => $this->songLength,
			'audioID' => $this->audioID,
			'imageID' => $this->imageID,
			'isrc' => $this->isrc,
			'lyricsID' => $this->lyricsID,
			'playcount' => $this->playcount,
			'bitDepth' => $this->bitDepth,
			'sampleRate' => $this->sampleRate,
		];
	}
}
