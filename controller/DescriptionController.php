<?php

includeController(ControllerType::TEXT_CONTROLLER);

/**
 * Descriptions of albums, artists and labels.
 */
class DescriptionController extends TextController
{
	protected const TABLE = "description";
	protected const ID = "descriptionID";
}
