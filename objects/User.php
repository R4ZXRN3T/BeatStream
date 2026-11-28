<?php

readonly class User implements JsonSerializable
{
	/**
	 * @param string $userPassword the password hash when loaded from the database,
	 *                             the plain password when passed to UserController::insertUser()
	 */
	public function __construct(
		private string  $userID,
		private string  $username,
		private string  $email,
		private string  $userPassword,
		private bool    $hasAccess,
		private bool    $isAdmin,
		private bool    $isArtist,
		private ?string $imageID
	)
	{
	}

	public function getUserID(): string
	{
		return $this->userID;
	}

	public function getUsername(): string
	{
		return $this->username;
	}

	public function getEmail(): string
	{
		return $this->email;
	}

	public function getUserPassword(): string
	{
		return $this->userPassword;
	}

	public function hasAccess(): bool
	{
		return $this->hasAccess;
	}

	public function isAdmin(): bool
	{
		return $this->isAdmin;
	}

	public function isArtist(): bool
	{
		return $this->isArtist;
	}

	public function getImageID(): ?string
	{
		return $this->imageID;
	}

	public function jsonSerialize(): array
	{
		return $this->toArray();
	}

	/**
	 * The password hash is never serialized. The email is only included when $includePrivate is true
	 * (the user themselves or an admin).
	 */
	public function toArray(bool $includePrivate = false): array
	{
		$data = [
			'userID' => $this->userID,
			'username' => $this->username,
			'hasAccess' => $this->hasAccess,
			'isAdmin' => $this->isAdmin,
			'isArtist' => $this->isArtist,
			'imageID' => $this->imageID,
		];
		if ($includePrivate) $data['email'] = $this->email;
		return $data;
	}
}
