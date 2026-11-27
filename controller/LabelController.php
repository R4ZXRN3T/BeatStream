<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/BaseController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/ImageController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/DescriptionController.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/objects/Label.php";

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
		$ids = array_values(array_unique(array_map('intval', $ids)));
		if ($ids === []) return [];

		$rows = self::indexBy(Database::fetchAll(
			"SELECT * FROM label WHERE labelID IN (" . Database::placeholders(count($ids)) . ")", $ids
		), "labelID");

		$labels = [];
		foreach ($ids as $id) {
			if (!isset($rows[$id])) continue;
			$row = $rows[$id];
			$labels[] = new Label((int)$row["labelID"], $row["name"] ?? "", self::nullableInt($row["descriptionID"]), self::nullableInt($row["imageID"]));
		}
		return $labels;
	}

	public static function getLabelByID(int $labelID): ?Label
	{
		return self::getByID($labelID);
	}

	/**
	 * The label's descriptionID is ignored, $description is stored as a new description row instead.
	 * @return int the new labelID
	 */
	public static function insertLabel(Label $label, ?string $description = null): int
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
	public static function deleteLabel(int $labelID): void
	{
		Database::transaction(function () use ($labelID) {
			$row = Database::fetchOne("SELECT imageID, descriptionID FROM label WHERE labelID = ?", [$labelID]);
			if ($row === null) return;

			Database::execute("UPDATE album SET labelID = NULL WHERE labelID = ?", [$labelID]);
			Database::execute("DELETE FROM label WHERE labelID = ?", [$labelID]);
			DescriptionController::deleteText(self::nullableInt($row["descriptionID"]));

			ImageController::deleteIfUnused(self::nullableInt($row["imageID"]));
		});
	}

	protected static function searchCondition(string $word): array
	{
		return ["label.name LIKE ? OR label.labelID = ?", [self::like($word), (int)$word]];
	}
}
