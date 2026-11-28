<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/dbConnection.php";

/**
 * Thin helper around the shared mysqli connection.
 *
 * Parameter types are inferred automatically (int/bool -> i, float -> d, everything else -> s),
 * so callers only pass the values: Database::fetchAll("SELECT ... WHERE id = ?", [$id]).
 */
final class Database
{
	/**
	 * Length of every generated primary key. IDs only use lowercase letters because the ID columns are
	 * case-insensitive, so 36^7 ≈ 78.4 billion possible IDs.
	 */
	public const ID_LENGTH = 7;
	private const ID_ALPHABET = "0123456789abcdefghijklmnopqrstuvwxyz";

	private static int $transactionDepth = 0;
	/** @var callable[] */
	private static array $afterCommit = [];

	/**
	 * Returns the first column of every row as a string.
	 * @return string[]
	 */
	public static function fetchIDs(string $sql, array $params = []): array
	{
		return array_map(fn(array $row) => (string)reset($row), self::fetchAll($sql, $params));
	}

	public static function fetchAll(string $sql, array $params = []): array
	{
		$stmt = self::run($sql, $params);
		$result = $stmt->get_result();
		$rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
		$stmt->close();
		return $rows;
	}

	private static function run(string $sql, array $params): mysqli_stmt
	{
		$stmt = self::conn()->prepare($sql);
		if ($stmt === false) throw new RuntimeException("Prepare failed: " . self::conn()->error);

		if ($params !== []) {
			$params = array_values($params);
			$types = "";
			foreach ($params as $i => $param) {
				if (is_bool($param)) {
					$params[$i] = (int)$param;
					$types .= "i";
				} elseif (is_int($param)) {
					$types .= "i";
				} elseif (is_float($param)) {
					$types .= "d";
				} else {
					$types .= "s";
				}
			}
			$stmt->bind_param($types, ...$params);
		}

		if (!$stmt->execute()) throw new RuntimeException("Execute failed: " . $stmt->error);
		return $stmt;
	}

	public static function conn(): mysqli
	{
		return DBConn::getConn();
	}

	/**
	 * Executes a statement and returns the number of affected rows.
	 */
	public static function execute(string $sql, array $params = []): int
	{
		$stmt = self::run($sql, $params);
		$affected = $stmt->affected_rows;
		$stmt->close();
		return $affected;
	}

	public static function placeholders(int $count): string
	{
		return implode(",", array_fill(0, $count, "?"));
	}

	/**
	 * Generates a random unused primary key of ID_LENGTH lowercase alphanumeric characters
	 * (cryptographically secure, so IDs can not be guessed or enumerated). The tables do not use AUTO_INCREMENT.
	 * $table and $column must be trusted identifiers (never user input).
	 */
	public static function generateID(string $table, string $column): string
	{
		do {
			$id = self::randomID();
		} while (self::fetchOne("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1", [$id]) !== null);
		return $id;
	}

	/**
	 * A random ID without checking whether it is in use, see generateID().
	 */
	public static function randomID(): string
	{
		$maxIndex = strlen(self::ID_ALPHABET) - 1;
		$id = "";
		try {
			for ($i = 0; $i < self::ID_LENGTH; $i++) $id .= self::ID_ALPHABET[random_int(0, $maxIndex)];
		} catch (Random\RandomException $e) {
			// Only happens if the OS provides no secure random source
			throw new RuntimeException("No secure random source available: " . $e->getMessage(), 0, $e);
		}
		return $id;
	}

	public static function fetchOne(string $sql, array $params = []): ?array
	{
		return self::fetchAll($sql, $params)[0] ?? null;
	}

	/**
	 * Whether $value has the format of an ID (does not check that it exists). Uppercase is accepted
	 * since the database compares IDs case-insensitively, see normalizeID().
	 */
	public static function isValidID(mixed $value): bool
	{
		return is_string($value) && preg_match("/^[0-9a-z]{" . self::ID_LENGTH . "}$/i", $value) === 1;
	}

	/**
	 * Lowercases an ID from user input, so it compares equal (===) to the IDs read from the database.
	 */
	public static function normalizeID(string $id): string
	{
		return strtolower($id);
	}

	/**
	 * Runs $callback inside a transaction. Nested calls join the outer transaction,
	 * so controllers can call each other (e.g. deleteUser -> deleteArtist -> deleteSong).
	 */
	public static function transaction(callable $callback): mixed
	{
		$outermost = self::$transactionDepth === 0;
		if ($outermost) self::conn()->begin_transaction();
		self::$transactionDepth++;

		// finally instead of catch + rethrow, so the exception passes through unchanged
		$succeeded = false;
		try {
			$result = $callback();
			if ($outermost) self::conn()->commit();
			$succeeded = true;
		} finally {
			self::$transactionDepth--;
			if ($outermost && !$succeeded) {
				self::conn()->rollback();
				self::$afterCommit = [];
			}
		}

		if ($outermost) {
			$tasks = self::$afterCommit;
			self::$afterCommit = [];
			foreach ($tasks as $task) $task();
		}
		return $result;
	}

	/**
	 * Queues work (e.g. deleting files) until the outermost transaction commits.
	 * Runs immediately when no transaction is active.
	 */
	public static function afterCommit(callable $task): void
	{
		if (self::$transactionDepth === 0) {
			$task();
		} else {
			self::$afterCommit[] = $task;
		}
	}
}
