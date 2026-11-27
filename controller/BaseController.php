<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/Database.php";

/**
 * Shared listing logic for all entity controllers.
 *
 * Every read works in two steps:
 *  1. select the matching primary keys (filtering, sorting, paging happen here, one row per entity)
 *  2. hydrate() those IDs into objects, preserving the order from step 1
 */
abstract class BaseController
{
	/** Table name. */
	protected const TABLE = "";
	/** Primary key column. */
	protected const ID = "";
	/** Public sort keys (lower-case) => SQL expressions. */
	public const SORT_COLUMNS = [];
	/** Default sort key (one of SORT_COLUMNS). */
	public const DEFAULT_SORT = "";
	/** Joins needed by SORT_COLUMNS. Must yield at most one row per entity. */
	protected const SORT_JOINS = "";
	/** Optional extra condition for getRandom(). */
	protected const RANDOM_WHERE = "1 = 1";

	public static function idExists(int $id): bool
	{
		return Database::fetchOne("SELECT 1 FROM " . static::TABLE . " WHERE " . static::ID . " = ? LIMIT 1", [$id]) !== null;
	}

	public static function getByID(int $id): ?object
	{
		return static::hydrate([$id])[0] ?? null;
	}

	/**
	 * @param int[] $ids
	 * @return object[] in the same order as $ids, missing IDs are skipped
	 */
	abstract public static function hydrate(array $ids): array;

	public static function isValidSort(string $sortBy): bool
	{
		return array_key_exists(strtolower($sortBy), static::SORT_COLUMNS);
	}

	/**
	 * Every whitespace separated word must match (AND), each word may match any searchable field (OR).
	 */
	public static function search(string $query, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		$words = preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY);
		if ($words === []) return static::getList($sortBy, $sortOrder, $limit, $offset);

		$conditions = [];
		$params = [];
		foreach ($words as $word) {
			[$condition, $conditionParams] = static::searchCondition($word);
			$conditions[] = "($condition)";
			array_push($params, ...$conditionParams);
		}

		return static::hydrate(self::selectIDs(implode(" AND ", $conditions), $params, $sortBy, $sortOrder, $limit, $offset));
	}

	public static function getList(?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		return static::hydrate(self::selectIDs("1 = 1", [], $sortBy, $sortOrder, $limit, $offset));
	}

	protected static function selectIDs(string $where, array $params, ?string $sortBy, string $sortOrder, ?int $limit, ?int $offset): array
	{
		$table = static::TABLE;
		$id = static::ID;

		$sortKey = strtolower($sortBy ?? static::DEFAULT_SORT);
		$sortColumn = static::SORT_COLUMNS[$sortKey] ?? static::SORT_COLUMNS[static::DEFAULT_SORT];
		$direction = strtoupper($sortOrder) === "DESC" ? "DESC" : "ASC";

		$sql = "SELECT $table.$id FROM $table " . static::SORT_JOINS . " WHERE $where ORDER BY $sortColumn $direction, $table.$id ASC";

		if ($limit !== null) {
			$sql .= " LIMIT ?";
			$params[] = max(0, $limit);
			if ($offset !== null) {
				$sql .= " OFFSET ?";
				$params[] = max(0, $offset);
			}
		}

		return Database::fetchIDs($sql, $params);
	}

	/**
	 * Builds the condition for one search word.
	 * @return array{0: string, 1: array} SQL condition (must reference only the main table) and its parameters
	 */
	abstract protected static function searchCondition(string $word): array;

	public static function getRandom(int $limit = 10): array
	{
		$ids = Database::fetchIDs(
			"SELECT " . static::TABLE . "." . static::ID . " FROM " . static::TABLE . " WHERE " . static::RANDOM_WHERE . " ORDER BY RAND() LIMIT ?",
			[max(0, $limit)]
		);
		return static::hydrate($ids);
	}

	/**
	 * Keys rows by an int column.
	 */
	protected static function indexBy(array $rows, string $column): array
	{
		$indexed = [];
		foreach ($rows as $row) $indexed[(int)$row[$column]] = $row;
		return $indexed;
	}

	/**
	 * Groups rows by an int column, preserving row order inside each group.
	 */
	protected static function groupBy(array $rows, string $column): array
	{
		$grouped = [];
		foreach ($rows as $row) $grouped[(int)$row[$column]][] = $row;
		return $grouped;
	}

	protected static function nullableInt(mixed $value): ?int
	{
		return $value === null ? null : (int)$value;
	}

	/**
	 * LIKE pattern matching $word anywhere, with % and _ in $word escaped.
	 */
	protected static function like(string $word): string
	{
		return '%' . addcslashes($word, '%_\\') . '%';
	}

	/**
	 * Throws if any of the IDs does not exist in $table.
	 * @param int[] $ids
	 */
	protected static function assertIDsExist(string $table, string $column, array $ids, string $label): void
	{
		$ids = array_values(array_unique(array_map('intval', $ids)));
		if ($ids === []) return;

		$found = Database::fetchIDs("SELECT `$column` FROM `$table` WHERE `$column` IN (" . Database::placeholders(count($ids)) . ")", $ids);
		$missing = array_diff($ids, $found);
		if ($missing !== []) throw new InvalidArgumentException("Unknown $label ID(s): " . implode(", ", $missing));
	}
}
