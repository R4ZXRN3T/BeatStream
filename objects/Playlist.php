<?php

readonly class Playlist implements JsonSerializable
{
	/**
	 * @param string[] $songIDs in playlist order (Liked Music: most recently added first)
	 * @param string $kind PlaylistController::KIND_NORMAL or KIND_LIKES
	 */
	public function __construct(
		private string  $playlistID,
		private string  $name,
		private array   $songIDs,
		private int     $length,
		private int     $duration,
		private ?string $imageID,
		private ?string $creatorID,
		private ?string $creatorName,
		private bool    $isPublic = false,
		private string  $kind = 'normal'
	)
	{
	}

	public function getPlaylistID(): string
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

	public function getImageID(): ?string
	{
		return $this->imageID;
	}

	public function getCreatorID(): ?string
	{
		return $this->creatorID;
	}

	public function getCreatorName(): ?string
	{
		return $this->creatorName;
	}

	/** Private playlists are only visible to their creator and admins. */
	public function isPublic(): bool
	{
		return $this->isPublic;
	}

	public function getKind(): string
	{
		return $this->kind;
	}

	/** Whether this is the creator's Liked Music playlist (can't be deleted or renamed). */
	public function isLikes(): bool
	{
		return $this->kind === 'likes';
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
			'isPublic' => $this->isPublic,
			'kind' => $this->kind,
		];
	}
}
