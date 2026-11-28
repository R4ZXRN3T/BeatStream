<?php

readonly class Artist implements JsonSerializable
{
	private ?DateTime $activeSince;

	public function __construct(
		private string  $artistID,
		private string  $name,
		?string         $activeSince,
		private ?string $descriptionID,
		private ?string $imageID,
		private ?string $userID
	)
	{
		$this->activeSince = $activeSince ? (date_create($activeSince) ?: null) : null;
	}

	public function getArtistID(): string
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
	public function getDescriptionID(): ?string
	{
		return $this->descriptionID;
	}

	public function getImageID(): ?string
	{
		return $this->imageID;
	}

	public function getUserID(): ?string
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
