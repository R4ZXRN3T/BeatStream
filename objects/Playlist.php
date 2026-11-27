<?php

class Playlist implements JsonSerializable
{
	/**
	 * @param int[] $songIDs in playlist order
	 */
	public function __construct(
		private int     $playlistID,
		private string  $name,
		private array   $songIDs,
		private int     $length,
		private int     $duration,
		private ?int    $imageID,
		private ?int    $creatorID,
		private ?string $creatorName
	)
	{
	}

	public function getPlaylistID(): int
	{
		return $this->playlistID;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getSongIDs(): array
	{
		return $this->songIDs;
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

	public function getImageID(): ?int
	{
		return $this->imageID;
	}

	public function getCreatorID(): ?int
	{
		return $this->creatorID;
	}

	public function getCreatorName(): ?string
	{
		return $this->creatorName;
	}

	public function jsonSerialize(): array
	{
		return [
			'playlistID' => $this->playlistID,
			'name' => $this->name,
			'songIDs' => $this->songIDs,
			'length' => $this->length,
			'duration' => $this->duration,
			'imageID' => $this->imageID,
			'creatorID' => $this->creatorID,
			'creatorName' => $this->creatorName,
		];
	}
}
