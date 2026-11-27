<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/BaseController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/ImageController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/objects/User.php";

class UserController extends BaseController
{
	protected const TABLE = "user";
	protected const ID = "userID";
	public const DEFAULT_SORT = "username";
	public const SORT_COLUMNS = [
		"userid" => "user.userID",
		"username" => "user.username",
		"email" => "user.email",
		"hasaccess" => "user.hasAccess",
		"isadmin" => "user.isAdmin",
		"isartist" => "user.isArtist",
	];

	/** Whether search() also matches email addresses, see searchUsers(). */
	private static bool $searchEmail = false;

	/** @return User[] */
	public static function hydrate(array $ids): array
	{
		$ids = array_values(array_unique(array_map('intval', $ids)));
		if ($ids === []) return [];

		$rows = self::indexBy(Database::fetchAll(
			"SELECT * FROM user WHERE userID IN (" . Database::placeholders(count($ids)) . ")", $ids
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
			(int)$row["userID"],
			$row["username"],
			$row["email"],
			$row["userPassword"],
			(bool)$row["hasAccess"],
			(bool)$row["isAdmin"],
			(bool)$row["isArtist"],
			self::nullableInt($row["imageID"])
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

	public static function getUserByID(int $userID): ?User
	{
		return self::getByID($userID);
	}

	public static function getUserByEmail(string $email): ?User
	{
		$row = Database::fetchOne("SELECT * FROM user WHERE email = ? LIMIT 1", [$email]);
		return $row === null ? null : self::fromRow($row);
	}

	public static function getUserArtistID(int $userID): ?int
	{
		$row = Database::fetchOne("SELECT artistID FROM artist WHERE userID = ? LIMIT 1", [$userID]);
		return $row === null ? null : (int)$row["artistID"];
	}

	/**
	 * Checks the password and transparently upgrades the stored hash if the algorithm or its cost changed.
	 */
	public static function verifyPassword(User $user, string $password): bool
	{
		if (!password_verify($password, $user->getUserPassword())) return false;

		if (password_needs_rehash($user->getUserPassword(), self::passwordAlgorithm())) {
			Database::execute("UPDATE user SET userPassword = ? WHERE userID = ?", [self::hashPassword($password), $user->getUserID()]);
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
	 * @param User $user getUserPassword() must return the plain password, it is hashed here
	 * @return int the new userID
	 * @throws InvalidArgumentException if the username or email is already taken
	 */
	public static function insertUser(User $user): int
	{
		if (self::usernameExists($user->getUsername())) throw new InvalidArgumentException("Username already exists");
		if (self::emailExists($user->getEmail())) throw new InvalidArgumentException("Email already exists");
		if ($user->getImageID() !== null) self::assertIDsExist("image", "imageID", [$user->getImageID()], "image");

		$userID = Database::generateID("user", "userID");
		Database::execute(
			"INSERT INTO user (userID, username, email, userPassword, hasAccess, isAdmin, isArtist, imageID) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
			[
				$userID, $user->getUsername(), $user->getEmail(), self::hashPassword($user->getUserPassword()),
				$user->hasAccess(), $user->isAdmin(), $user->isArtist(), $user->getImageID()
			]
		);
		return $userID;
	}

	public static function usernameExists(string $username): bool
	{
		return Database::fetchOne("SELECT 1 FROM user WHERE username = ? LIMIT 1", [$username]) !== null;
	}

	public static function emailExists(string $email): bool
	{
		return Database::fetchOne("SELECT 1 FROM user WHERE email = ? LIMIT 1", [$email]) !== null;
	}

	/**
	 * Updates username, email and image, and the password if $newPassword is given (plain, hashed here).
	 * The previous image is deleted if nothing references it anymore. Access and admin flags are not changed.
	 * @throws InvalidArgumentException if the username or email is taken by another user
	 */
	public static function updateUser(int $userID, string $username, string $email, ?int $imageID, ?string $newPassword = null): void
	{
		if (Database::fetchOne("SELECT 1 FROM user WHERE username = ? AND userID <> ? LIMIT 1", [$username, $userID]) !== null) {
			throw new InvalidArgumentException("Username already exists");
		}
		if (Database::fetchOne("SELECT 1 FROM user WHERE email = ? AND userID <> ? LIMIT 1", [$email, $userID]) !== null) {
			throw new InvalidArgumentException("Email already exists");
		}
		if ($imageID !== null) self::assertIDsExist("image", "imageID", [$imageID], "image");

		Database::transaction(function () use ($userID, $username, $email, $imageID, $newPassword) {
			$row = Database::fetchOne("SELECT imageID FROM user WHERE userID = ?", [$userID]);
			if ($row === null) throw new InvalidArgumentException("User not found");

			Database::execute("UPDATE user SET username = ?, email = ?, imageID = ? WHERE userID = ?", [$username, $email, $imageID, $userID]);
			if ($newPassword !== null) {
				Database::execute("UPDATE user SET userPassword = ? WHERE userID = ?", [self::hashPassword($newPassword), $userID]);
			}

			$oldImageID = self::nullableInt($row["imageID"]);
			if ($oldImageID !== $imageID) ImageController::deleteIfUnused($oldImageID);
		});
	}

	/** @return bool false if the user does not exist */
	public static function setAdmin(int $userID, bool $isAdmin): bool
	{
		if (!self::idExists($userID)) return false;
		Database::execute("UPDATE user SET isAdmin = ? WHERE userID = ?", [$isAdmin, $userID]);
		return true;
	}

	/** @return bool false if the user does not exist */
	public static function setAccess(int $userID, bool $hasAccess): bool
	{
		if (!self::idExists($userID)) return false;
		Database::execute("UPDATE user SET hasAccess = ? WHERE userID = ?", [$hasAccess, $userID]);
		return true;
	}

	/**
	 * Deletes the user with their playlists, artist profile (see ArtistController::deleteArtist()), API keys and image.
	 */
	public static function deleteUser(int $userID): void
	{
		require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/PlaylistController.php";
		require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/ArtistController.php";

		Database::transaction(function () use ($userID) {
			$row = Database::fetchOne("SELECT imageID FROM user WHERE userID = ?", [$userID]);
			if ($row === null) return;

			foreach (Database::fetchIDs("SELECT playlistID FROM playlist WHERE creatorID = ?", [$userID]) as $playlistID) {
				PlaylistController::deletePlaylist($playlistID);
			}
			foreach (Database::fetchIDs("SELECT artistID FROM artist WHERE userID = ?", [$userID]) as $artistID) {
				ArtistController::deleteArtist($artistID);
			}

			Database::execute("DELETE FROM api_key WHERE userID = ?", [$userID]);
			Database::execute("DELETE FROM user WHERE userID = ?", [$userID]);

			ImageController::deleteIfUnused(self::nullableInt($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		if (self::$searchEmail) {
			return ["user.username LIKE ? OR user.email LIKE ? OR user.userID = ?", [self::like($word), self::like($word), (int)$word]];
		}
		return ["user.username LIKE ? OR user.userID = ?", [self::like($word), (int)$word]];
	}
}
