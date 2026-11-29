<?php

includeController(ControllerType::BASE_CONTROLLER);
includeController(ControllerType::IMAGE_CONTROLLER);
includeController(ControllerType::DESCRIPTION_CONTROLLER);
includeObject(ObjectType::LABEL);

/** @extends BaseController<Label> */
class LabelController extends BaseController
{
	protected const TABLE = "label";
	protected const ID = "labelID";
	public const DEFAULT_SORT = "name";
	public const SORT_COLUMNS = [
		"labelid" => "label.labelID",
		"name" => "label.name",
	];

	/** @return Label[] */
	public static function hydrate(array $ids): array
	{
		$ids = self::uniqueIDs($ids);
		if ($ids === []) return [];

		$rows = self::indexBy(Database::fetchAll(
			"SELECT * FROM label WHERE labelID IN (" . Database::placeholders(count($ids)) . ")", $ids
		), "labelID");

		$labels = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$labels[] = new Label((string)$row["labelID"], $row["name"] ?? "", self::nullableID($row["descriptionID"]), self::nullableID($row["imageID"]));
		}
		return $labels;
	}

	public static function getLabelByID(string $labelID): ?Label
	{
		return self::getByID($labelID);
	}

	/**
	 * The label's descriptionID is ignored, $description is stored as a new description row instead.
	 * @return string the new labelID
	 */
	public static function insertLabel(Label $label, ?string $description = null): string
	{
		if ($label->getImageID() !== null) self::assertIDsExist("image", "imageID", [$label->getImageID()], "image");

		return Database::transaction(function () use ($label, $description) {
			$labelID = Database::generateID("label", "labelID");
			Database::execute(
				"INSERT INTO label (labelID, name, descriptionID, imageID) VALUES (?, ?, ?, ?)",
				[$labelID, $label->getName(), DescriptionController::insertText($description), $label->getImageID()]
			);
			return $labelID;
		});
	}

	/**
	 * Deletes the label, its description and its image (if unused elsewhere). Albums of the label are kept, their labelID is cleared.
	 */
	public static function deleteLabel(string $labelID): void
	{
		Database::transaction(function () use ($labelID) {
			$row = Database::fetchOne("SELECT imageID, descriptionID FROM label WHERE labelID = ?", [$labelID]);
			if ($row === null) return;

			Database::execute("UPDATE album SET labelID = NULL WHERE labelID = ?", [$labelID]);
			Database::execute("DELETE FROM label WHERE labelID = ?", [$labelID]);
			DescriptionController::deleteText(self::nullableID($row["descriptionID"]));

			ImageController::deleteIfUnused(self::nullableID($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		return ["LOWER(label.name) LIKE LOWER(?) OR label.labelID = LOWER(?)", [self::like($word), $word]];
	}
}
