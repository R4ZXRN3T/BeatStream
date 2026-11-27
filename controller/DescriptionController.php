<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/TextController.php";

/**
 * Descriptions of albums, artists and labels.
 */
class DescriptionController extends TextController
{
	protected const TABLE = "description";
	protected const ID = "descriptionID";
}
