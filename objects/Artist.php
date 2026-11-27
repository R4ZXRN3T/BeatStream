<?php

class Artist implements JsonSerializable
{
	private ?DateTime $activeSince;

	public function __construct(
		private int    $artistID,
		private string $name,
		?string        $activeSince,
		private ?int   $descriptionID,
		private ?int   $imageID,
		private ?int   $userID
	)
	{
		$this->activeSince = $activeSince ? new DateTime($activeSince) : null;
	}

	public function getArtistID(): int
	{
		return $this->artistID;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getActiveSince(): ?DateTime
	{
		return $this->activeSince;
	}

	/** ID of the description text (see DescriptionController), null if there is none. */
	public function getDescriptionID(): ?int
	{
		return $this->descriptionID;
	}

	public function getImageID(): ?int
	{
		return $this->imageID;
	}

	public function getUserID(): ?int
	{
		return $this->userID;
	}

	public function jsonSerialize(): array
	{
		return [
			'artistID' => $this->artistID,
			'name' => $this->name,
			'activeSince' => $this->activeSince?->format('Y-m-d'),
			'descriptionID' => $this->descriptionID,
			'imageID' => $this->imageID,
			'userID' => $this->userID,
		];
	}
}
