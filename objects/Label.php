<?php

readonly class Label implements JsonSerializable
{
	public function __construct(
		private string  $labelID,
		private string  $name,
		private ?string $descriptionID,
		private ?string $imageID
	)
	{
	}

	public function getLabelID(): string
	{
		return $this->labelID;
	}

	public function getName(): string
	{
		return $this->name;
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
