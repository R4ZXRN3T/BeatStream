<?php

class Label implements JsonSerializable
{
	public function __construct(
		private int    $labelID,
		private string $name,
		private ?int   $descriptionID,
		private ?int   $imageID
	)
	{
	}

	public function getLabelID(): int
	{
		return $this->labelID;
	}

	public function getName(): string
	{
		return $this->name;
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

	public function jsonSerialize(): array
	{
		return [
			'labelID' => $this->labelID,
			'name' => $this->name,
			'descriptionID' => $this->descriptionID,
			'imageID' => $this->imageID,
		];
	}
}
