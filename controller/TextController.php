<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/Database.php";

/**
 * Long texts (lyrics, descriptions) live in their own tables so that listing songs, albums, etc. stays light.
 * The owning row only stores the ID, the text itself is fetched on demand.
 * Every text row belongs to exactly one owner and is deleted together with it.
 */
abstract class TextController
{
	/** Table name. */
	protected const TABLE = "";
	/** Primary key column. */
	protected const ID = "";

	public static function getText(int $id): ?string
	{
		$row = Database::fetchOne("SELECT content FROM " . static::TABLE . " WHERE " . static::ID . " = ?", [$id]);
		return $row === null ? null : (string)$row["content"];
	}

	/**
	 * Stores the text as given (no trimming or reformatting beyond turning blank text into null).
	 * @return int|null the new ID, null if $content is null or blank
	 */
	public static function insertText(?string $content): ?int
	{
		if ($content === null || trim($content) === "") return null;

		$id = Database::generateID(static::TABLE, static::ID);
		Database::execute("INSERT INTO " . static::TABLE . " (" . static::ID . ", content) VALUES (?, ?)", [$id, $content]);
		return $id;
	}

	/**
	 * Must be called after the owning row was deleted or no longer references $id.
	 */
	public static function deleteText(?int $id): void
	{
		if ($id === null) return;
		Database::execute("DELETE FROM " . static::TABLE . " WHERE " . static::ID . " = ?", [$id]);
	}
}
