<?php

readonly class Album implements JsonSerializable
{
	private ?DateTime $releaseDate;

	/**
	 * @param string[] $songIDs in track order
	 * @param string[] $artists display names, same order as $artistIDs
	 * @param string[] $artistIDs
	 */
	public function __construct(
		private string  $albumID,
		private string  $title,
		private array   $songIDs,
		private array   $artists,
		private array   $artistIDs,
		private int     $length,
		private int     $duration,
		?string         $releaseDate,
		private ?string $descriptionID = null,
		private bool    $isSingle = false,
		private ?string $labelID = null,
		private ?string $labelName = null,
		private ?string $catalogNumber = null,
		private ?string $imageID = null,
		private int     $playcount = 0
	)
	{
		$this->releaseDate = $releaseDate ? (date_create($releaseDate) ?: null) : null;
	}

	public function getAlbumID(): string
	{
		return $this->albumID;
	}

	public function getTitle(): string
	{
		return $this->title;
	}

	public function getSongIDs(): array
	{
		return $this->songIDs;
	}

	public function getArtists(): array
	{
		return $this->artists;
	}

	public function getArtistIDs(): array
	{
		return $this->artistIDs;
	}

	public function getLength(): int
	{
		return $this->length;
	}

	public function getDuration(): int
	{
		return $this->duration;
	}

	public function getFormattedDuration(): string
	{
		$seconds = intdiv($this->duration, 1000);
		$hours = intdiv($seconds, 3600);
		$minutes = intdiv($seconds % 3600, 60);
		$remainingSeconds = $seconds % 60;

		return $hours >= 1 ? sprintf("%d:%02d:%02d", $hours, $minutes, $remainingSeconds) : sprintf("%d:%02d", $minutes, $remainingSeconds);
	}

	public function getReleaseDate(): ?DateTime
	{
		return $this->releaseDate;
	}

	/** ID of the description text (see DescriptionController), null if there is none. */
	public function getDescriptionID(): ?string
	{
		return $this->descriptionID;
	}

	public function isSingle(): bool
	{
		return $this->isSingle;
	}

	public function getLabelID(): ?string
	{
		return $this->labelID;
	}

	public function getLabelName(): ?string
	{
		return $this->labelName;
	}

	public function getCatalogNumber(): ?string
	{
		return $this->catalogNumber;
	}

	public function getImageID(): ?string
	{
		return $this->imageID;
	}

	/** Number of plays recorded for this album, see PlayController. */
	public function getPlaycount(): int
	{
		return $this->playcount;
	}

	public function jsonSerialize(): array
	{
		return [
			'albumID' => $this->albumID,
			'title' => $this->title,
			'songIDs' => $this->songIDs,
			'artists' => $this->artists,
			'artistIDs' => $this->artistIDs,
			'length' => $this->length,
			'duration' => $this->duration,
			'releaseDate' => $this->releaseDate?->format('Y-m-d'),
			'descriptionID' => $this->descriptionID,
			'isSingle' => $this->isSingle,
			'labelID' => $this->labelID,
			'labelName' => $this->labelName,
			'catalogNumber' => $this->catalogNumber,
			'imageID' => $this->imageID,
			'playcount' => $this->playcount,
		];
	}
}
