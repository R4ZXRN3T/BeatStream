<?php

includeController(ControllerType::DATABASE);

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

	public static function getText(string $id): ?string
	{
		$table = static::TABLE;
		$idColumn = static::ID;
		$row = Database::fetchOne("SELECT content FROM $table WHERE $idColumn = ?", [$id]);
		return $row === null ? null : (string)$row["content"];
	}

	/**
	 * Sets the text of an owner that currently references $id (null if it has none). The row is updated in place or,
	 * if the owner had no text yet, inserted.
	 * @return string|null the ID the owner must reference, null if $content is null or blank. In that case call
	 *     deleteText($id) once the owner no longer references the old row.
	 */
	public static function updateText(?string $id, ?string $content): ?string
	{
		if ($content === null || trim($content) === "") return null;
		if ($id === null) return static::insertText($content);

		$table = static::TABLE;
		$idColumn = static::ID;
		Database::execute("UPDATE $table SET content = ? WHERE $idColumn = ?", [$content, $id]);
		return $id;
	}

	/**
	 * Stores the text as given (no trimming or reformatting beyond turning blank text into null).
	 * @return string|null the new ID, null if $content is null or blank
	 */
	public static function insertText(?string $content): ?string
	{
		if ($content === null || trim($content) === "") return null;

		$table = static::TABLE;
		$idColumn = static::ID;
		$id = Database::generateID($table, $idColumn);
		Database::execute("INSERT INTO $table ($idColumn, content) VALUES (?, ?)", [$id, $content]);
		return $id;
	}

	/**
	 * Must be called after the owning row was deleted or no longer references $id.
	 */
	public static function deleteText(?string $id): void
	{
		if ($id === null) return;
		$table = static::TABLE;
		$idColumn = static::ID;
		Database::execute("DELETE FROM $table WHERE $idColumn = ?", [$id]);
	}
}
