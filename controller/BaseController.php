<?php

includeController(ControllerType::DATABASE);

/**
 * Shared listing logic for all entity controllers.
 *
 * Every read works in two steps:
 *  1. select the matching primary keys (filtering, sorting, paging happen here, one row per entity)
 *  2. hydrate() those IDs into objects, preserving the order from step 1
 *
 * @template T of object the entity class, e.g. Song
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

	public static function idExists(string $id): bool
	{
		$table = static::TABLE;
		$idColumn = static::ID;
		return Database::fetchOne("SELECT 1 FROM $table WHERE $idColumn = ? LIMIT 1", [$id]) !== null;
	}

	/** @return T|null */
	public static function getByID(string $id): ?object
	{
		return static::hydrate([$id])[0] ?? null;
	}

	/**
	 * @param string[] $ids
	 * @return T[] in the same order as $ids, missing IDs are skipped
	 */
	abstract public static function hydrate(array $ids): array;

	public static function isValidSort(string $sortBy): bool
	{
		return array_key_exists(strtolower($sortBy), static::SORT_COLUMNS);
	}

	/**
	 * Every whitespace separated word must match (AND), each word may match any searchable field (OR).
	 * @return T[]
	 */
	public static function search(string $query, ?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		[$where, $params] = static::searchWhere($query);
		return static::hydrate(self::selectIDs($where, $params, $sortBy, $sortOrder, $limit, $offset));
	}

	/**
	 * The WHERE condition of search(), "1 = 1" for an empty query.
	 * @return array{0: string, 1: array} SQL condition and its parameters
	 */
	protected static function searchWhere(string $query): array
	{
		$words = preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY);
		if ($words === []) return ["1 = 1", []];

		$conditions = [];
		$params = [];
		foreach ($words as $word) {
			[$condition, $conditionParams] = static::searchCondition($word);
			$conditions[] = "($condition)";
			array_push($params, ...$conditionParams);
		}
		return [implode(" AND ", $conditions), $params];
	}

	/**
	 * Builds the condition for one search word.
	 * @return array{0: string, 1: array} SQL condition (must reference only the main table) and its parameters
	 */
	abstract protected static function searchCondition(string $word): array;

	protected static function selectIDs(string $where, array $params, ?string $sortBy, string $sortOrder, ?int $limit, ?int $offset): array
	{
		$table = static::TABLE;
		$id = static::ID;

		$sortKey = strtolower($sortBy ?? static::DEFAULT_SORT);
		$sortColumn = static::SORT_COLUMNS[$sortKey] ?? static::SORT_COLUMNS[static::DEFAULT_SORT];
		// Missing values (e.g. no release date) first when ascending, last when descending
		$orderBy = Database::orderBy($sortColumn, strtoupper($sortOrder) === "DESC");

		$sql = "SELECT $table.$id FROM $table " . static::SORT_JOINS . " WHERE $where ORDER BY $orderBy, $table.$id";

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

	/** @return T[] */
	public static function getList(?string $sortBy = null, string $sortOrder = "ASC", ?int $limit = null, ?int $offset = null): array
	{
		return static::hydrate(self::selectIDs("1 = 1", [], $sortBy, $sortOrder, $limit, $offset));
	}

	/** @return T[] */
	public static function getRandom(int $limit = 10): array
	{
		$table = static::TABLE;
		$id = static::ID;
		$where = static::RANDOM_WHERE;
		$ids = Database::fetchIDs("SELECT $table.$id FROM $table WHERE $where ORDER BY RANDOM() LIMIT ?", [max(0, $limit)]);
		return static::hydrate($ids);
	}

	/**
	 * Keys rows by an ID column.
	 * Note: PHP turns all-digit keys like "123456" into ints, so only look rows up by key, never compare keys strictly.
	 */
	protected static function indexBy(array $rows, string $column): array
	{
		$indexed = [];
		foreach ($rows as $row) $indexed[(string)$row[$column]] = $row;
		return $indexed;
	}

	/**
	 * Groups rows by an ID column, preserving row order inside each group. See indexBy() regarding keys.
	 */
	protected static function groupBy(array $rows, string $column): array
	{
		$grouped = [];
		foreach ($rows as $row) $grouped[(string)$row[$column]][] = $row;
		return $grouped;
	}

	protected static function nullableID(mixed $value): ?string
	{
		return $value === null ? null : (string)$value;
	}

	/**
	 * (I)LIKE pattern matching $word anywhere, with % and _ in $word escaped.
	 */
	protected static function like(string $word): string
	{
		return '%' . addcslashes($word, '%_\\') . '%';
	}

	/**
	 * Throws if any of the IDs does not exist in $table.
	 * @param string[] $ids
	 */
	protected static function assertIDsExist(string $table, string $column, array $ids, string $label): void
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return;

		$found = Database::fetchIDs("SELECT $column FROM $table WHERE $column IN (" . Database::placeholders(count($ids)) . ")", $ids);
		$missing = array_diff($ids, $found);
		if ($missing !== []) throw new InvalidArgumentException("Unknown $label ID(s): " . implode(", ", $missing));
	}

	/**
	 * Normalizes a list of IDs to unique strings, preserving order.
	 * @return string[]
	 */
	protected static function uniqueIDs(array $ids): array
	{
		return array_map(fn($id) => Database::normalizeID((string)$id), $ids)
				|> array_unique(...)
				|> array_values(...);
	}
}
