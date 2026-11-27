<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/Database.php";

class ApiController
{
	private const DEFAULT_LIFETIME = "+30 days";

	/**
	 * @param DateTime|null $expiresAt only used when $canExpire is true, defaults to 30 days from now
	 * @return string the new API key (64 hex characters)
	 */
	public static function createApiKey(int $userID, bool $canExpire = true, ?DateTime $expiresAt = null, bool $adminAccess = false): string
	{
		do {
			$apiKey = bin2hex(random_bytes(32));
		} while (self::getApiKeyRow($apiKey) !== null);

		$expires = $canExpire ? ($expiresAt ?? new DateTime(self::DEFAULT_LIFETIME))->format("Y-m-d H:i:s") : null;

		Database::execute(
			"INSERT INTO api_key (apiKey, userID, canExpire, expirationDate, adminAccess) VALUES (?, ?, ?, ?, ?)",
			[$apiKey, $userID, $canExpire, $expires, $adminAccess]
		);
		return $apiKey;
	}

	private static function getApiKeyRow(string $apiKey): ?array
	{
		return Database::fetchOne("SELECT apiKey, userID, canExpire, expirationDate, adminAccess FROM api_key WHERE apiKey = ?", [$apiKey]);
	}

	public static function isApiKeyValid(string $apiKey): bool
	{
		return self::apiKeyStatus($apiKey)["valid"];
	}

	/**
	 * @return array{valid: bool, status: string, userID: ?int, adminAccess: bool}
	 */
	public static function apiKeyStatus(string $apiKey): array
	{
		$row = self::getApiKeyRow($apiKey);
		if ($row === null) return ["valid" => false, "status" => "API key is invalid", "userID" => null, "adminAccess" => false];

		$valid = !$row["canExpire"] || ($row["expirationDate"] !== null && strtotime($row["expirationDate"]) > time());
		return [
			"valid" => $valid,
			"status" => $valid ? "valid" : "API key is expired",
			"userID" => $row["userID"] === null ? null : (int)$row["userID"],
			"adminAccess" => (bool)$row["adminAccess"],
		];
	}

	public static function apiKeyBelongsToUser(string $apiKey, int $userID): bool
	{
		return Database::fetchOne("SELECT 1 FROM api_key WHERE apiKey = ? AND userID = ?", [$apiKey, $userID]) !== null;
	}

	/**
	 * @return array<array{apiKey: string, canExpire: bool, expirationDate: ?string, adminAccess: bool, expired: bool}>
	 */
	public static function getUserApiKeys(int $userID): array
	{
		$rows = Database::fetchAll(
			"SELECT apiKey, canExpire, expirationDate, adminAccess FROM api_key WHERE userID = ? ORDER BY canExpire, expirationDate DESC",
			[$userID]
		);
		return array_map(fn(array $row) => [
			"apiKey" => $row["apiKey"],
			"canExpire" => (bool)$row["canExpire"],
			"expirationDate" => $row["canExpire"] ? $row["expirationDate"] : null,
			"adminAccess" => (bool)$row["adminAccess"],
			"expired" => $row["canExpire"] && ($row["expirationDate"] === null || strtotime($row["expirationDate"]) <= time()),
		], $rows);
	}

	public static function deleteApiKey(string $apiKey): bool
	{
		return Database::execute("DELETE FROM api_key WHERE apiKey = ?", [$apiKey]) > 0;
	}

	public static function deleteUserApiKeys(int $userID): int
	{
		return Database::execute("DELETE FROM api_key WHERE userID = ?", [$userID]);
	}
}
