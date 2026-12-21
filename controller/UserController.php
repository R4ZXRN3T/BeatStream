<?php

includeController(ControllerType::BASE_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeObject(ObjectType::USER);

/** @extends BaseController<User> */
class UserController extends BaseController
{
	protected const string TABLE = "users";
	protected const string ID = "userID";
	public const string DEFAULT_SORT = "username";
	public const array SORT_COLUMNS = [
		"userid" => "users.userID",
		"username" => "users.username",
		"email" => "users.email",
		"hasaccess" => "users.hasAccess",
		"isadmin" => "users.isAdmin",
		"isartist" => "users.isArtist",
	];

	/** Whether search() also matches email addresses, see searchUsers(). */
	private static bool $searchEmail = false;

	/** @return User[] */
	public static function hydrate(array $ids): array
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return [];

		$rows = self::indexBy(Database::fetchAll(
			"SELECT * FROM users WHERE userID IN (" . Database::placeholders(count($ids)) . ")", $ids
		), "userID");

		$users = [];
		foreach ($ids as $id) {
			if (isset($rows[$id])) $users[] = self::fromRow($rows[$id]);
		}
		return $users;
	}

	private static function fromRow(array $row): User
	{
		return new User(
			(string)$row["userID"],
			$row["username"],
			$row["email"],
			$row["userPassword"],
			(bool)$row["hasAccess"],
			(bool)$row["isAdmin"],
			(bool)$row["isArtist"],
			self::nullableID($row["imageID"]),
			(bool)($row["recommendationsEnabled"] ?? true),
			(bool)($row["historyPaused"] ?? false)
		);
	}

	/**
	 * Like search(), but can also match email addresses. Only enable $includeEmail for admins.
	 * @return User[]
	 */
	public static function searchUsers(string $query, bool $includeEmail, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		self::$searchEmail = $includeEmail;
		try {
			return self::search($query, $sortBy, $sortOrder, $limit, $offset);
		} finally {
			self::$searchEmail = false;
		}
	}

	public static function getUserByID(string $userID): ?User
	{
		return self::getByID($userID);
	}

	public static function getUserByEmail(string $email): ?User
	{
		$row = Database::fetchOne("SELECT * FROM users WHERE email = ? LIMIT 1", [$email]);
		return $row === null ? null : self::fromRow($row);
	}

	public static function getUserArtistID(string $userID): ?string
	{
		$row = Database::fetchOne("SELECT artistID FROM artist WHERE userID = ? LIMIT 1", [$userID]);
		return $row === null ? null : (string)$row["artistID"];
	}

	/**
	 * Checks the password and transparently upgrades the stored hash if the algorithm or its cost changed.
	 */
	public static function verifyPassword(User $user, string $password): bool
	{
		if (!password_verify($password, $user->getUserPassword())) return false;

		if (password_needs_rehash($user->getUserPassword(), self::passwordAlgorithm())) {
			Database::execute("UPDATE users SET userPassword = ? WHERE userID = ?", [self::hashPassword($password), $user->getUserID()]);
		}
		return true;
	}

	/** Argon2id when available (see toAdd.txt), otherwise PHP's default (bcrypt). */
	private static function passwordAlgorithm(): string
	{
		return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
	}

	public static function hashPassword(string $password): string
	{
		return password_hash($password, self::passwordAlgorithm());
	}

	/**
	 * Inserts the user together with their (private) Liked Music playlist.
	 * @param User $user getUserPassword() must return the plain password, it is hashed here
	 * @return string the new userID
	 * @throws InvalidArgumentException if the username or email is already taken
	 */
	public static function insertUser(User $user): string
	{
		if (self::usernameExists($user->getUsername())) throw new InvalidArgumentException("Username already exists");
		if (self::emailExists($user->getEmail())) throw new InvalidArgumentException("Email already exists");
		if ($user->getImageID() !== null) self::assertIDsExist("image", "imageID", [$user->getImageID()], "image");

		includeController(ControllerType::PLAYLIST_CONTROLLER);
		$passwordHash = self::hashPassword($user->getUserPassword());

		return Database::transaction(function () use ($user, $passwordHash) {
			$userID = Database::generateID("users", "userID");
			Database::execute(
				"INSERT INTO users (userID, username, email, userPassword, hasAccess, isAdmin, isArtist, imageID) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
				[
					$userID, $user->getUsername(), $user->getEmail(), $passwordHash,
					$user->hasAccess(), $user->isAdmin(), $user->isArtist(), $user->getImageID()
				]
			);
			PlaylistController::createLikesPlaylist($userID);
			return $userID;
		});
	}

	public static function usernameExists(string $username): bool
	{
		return Database::fetchOne("SELECT 1 FROM users WHERE username = ? LIMIT 1", [$username]) !== null;
	}

	public static function emailExists(string $email): bool
	{
		return Database::fetchOne("SELECT 1 FROM users WHERE email = ? LIMIT 1", [$email]) !== null;
	}

	/**
	 * Updates username, email and image, and the password if $newPassword is given (plain, hashed here).
	 * The previous image is deleted if nothing references it anymore. Access and admin flags are not changed.
	 * @throws InvalidArgumentException if the username or email is taken by another user
	 */
	public static function updateUser(string $userID, string $username, string $email, ?string $imageID, ?string $newPassword = null): void
	{
		if (Database::fetchOne("SELECT 1 FROM users WHERE username = ? AND userID <> ? LIMIT 1", [$username, $userID]) !== null) {
			throw new InvalidArgumentException("Username already exists");
		}
		if (Database::fetchOne("SELECT 1 FROM users WHERE email = ? AND userID <> ? LIMIT 1", [$email, $userID]) !== null) {
			throw new InvalidArgumentException("Email already exists");
		}
		if ($imageID !== null) self::assertIDsExist("image", "imageID", [$imageID], "image");

		Database::transaction(function () use ($userID, $username, $email, $imageID, $newPassword) {
			$row = Database::fetchOne("SELECT imageID FROM users WHERE userID = ?", [$userID]);
			if ($row === null) throw new InvalidArgumentException("User not found");

			Database::execute("UPDATE users SET username = ?, email = ?, imageID = ? WHERE userID = ?", [$username, $email, $imageID, $userID]);
			if ($newPassword !== null) {
				Database::execute("UPDATE users SET userPassword = ? WHERE userID = ?", [self::hashPassword($newPassword), $userID]);
			}

			$oldImageID = self::nullableID($row["imageID"]);
			if ($oldImageID !== $imageID) ImageController::deleteIfUnused($oldImageID);
		});
	}

	/**
	 * Changes the recommendation settings, null keeps a setting (see User::recommendationsEnabled() and
	 * User::isHistoryPaused()).
	 */
	public static function updateRecommendationSettings(string $userID, ?bool $recommendationsEnabled, ?bool $historyPaused): void
	{
		Database::execute(
			"UPDATE users SET recommendationsEnabled = COALESCE(?, recommendationsEnabled), historyPaused = COALESCE(?, historyPaused) WHERE userID = ?",
			[$recommendationsEnabled, $historyPaused, $userID]
		);
	}

	/** @return bool false if the user does not exist */
	public static function setAdmin(string $userID, bool $isAdmin): bool
	{
		if (!self::idExists($userID)) return false;
		Database::execute("UPDATE users SET isAdmin = ? WHERE userID = ?", [$isAdmin, $userID]);
		return true;
	}

	/** @return bool false if the user does not exist */
	public static function setAccess(string $userID, bool $hasAccess): bool
	{
		if (!self::idExists($userID)) return false;
		Database::execute("UPDATE users SET hasAccess = ? WHERE userID = ?", [$hasAccess, $userID]);
		return true;
	}

	/**
	 * Deletes the user with their playlists (including Liked Music), artist profile (see ArtistController::deleteArtist()),
	 * API keys, scrobbling services and image. Their plays are kept without the user, so play counts don't change.
	 */
	public static function deleteUser(string $userID): void
	{
		includeController(ControllerType::PLAYLIST_CONTROLLER);
		includeController(ControllerType::ARTIST_CONTROLLER);
		includeController(ControllerType::PLAY_CONTROLLER);
		includeController(ControllerType::INTEGRATION_CONTROLLER);

		Database::transaction(function () use ($userID) {
			$row = Database::fetchOne("SELECT imageID FROM users WHERE userID = ?", [$userID]);
			if ($row === null) return;

			foreach (Database::fetchIDs("SELECT playlistID FROM playlist WHERE creatorID = ?", [$userID]) as $playlistID) {
				PlaylistController::deletePlaylist($playlistID, true);
			}
			foreach (Database::fetchIDs("SELECT artistID FROM artist WHERE userID = ?", [$userID]) as $artistID) {
				ArtistController::deleteArtist($artistID);
			}

			PlayController::anonymizeUser($userID);
			IntegrationController::deleteUser($userID);
			Database::execute("DELETE FROM api_key WHERE userID = ?", [$userID]);
			Database::execute("DELETE FROM users WHERE userID = ?", [$userID]);

			ImageController::deleteIfUnused(self::nullableID($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		if (self::$searchEmail) {
			return ["LOWER(users.username) LIKE LOWER(?) OR LOWER(users.email) LIKE LOWER(?) OR users.userID = LOWER(?)", [self::like($word), self::like($word), $word]];
		}
		return ["LOWER(users.username) LIKE LOWER(?) OR users.userID = LOWER(?)", [self::like($word), $word]];
	}
}
