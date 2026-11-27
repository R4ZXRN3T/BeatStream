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
	private static int $transactionDepth = 0;
	/** @var callable[] */
	private static array $afterCommit = [];

	/**
	 * Returns the first column of every row, cast to int.
	 */
	public static function fetchIDs(string $sql, array $params = []): array
	{
		return array_map(fn(array $row) => (int)reset($row), self::fetchAll($sql, $params));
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
	 * Generates a random unused primary key. The tables do not use AUTO_INCREMENT.
	 * $table and $column must be trusted identifiers (never user input).
	 */
	public static function generateID(string $table, string $column): int
	{
		do {
			$id = random_int(1, 2147483647);
		} while (self::fetchOne("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1", [$id]) !== null);
		return $id;
	}

	public static function fetchOne(string $sql, array $params = []): ?array
	{
		return self::fetchAll($sql, $params)[0] ?? null;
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

		try {
			$result = $callback();
			self::$transactionDepth--;
			if ($outermost) {
				self::conn()->commit();
				$tasks = self::$afterCommit;
				self::$afterCommit = [];
				foreach ($tasks as $task) $task();
			}
			return $result;
		} catch (Throwable $e) {
			self::$transactionDepth--;
			if ($outermost) {
				self::conn()->rollback();
				self::$afterCommit = [];
			}
			throw $e;
		}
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
