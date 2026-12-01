<?php

includeController(ControllerType::TEXT_CONTROLLER);

/**
 * Descriptions of albums, artists and labels.
 */
class DescriptionController extends TextController
{
	protected const string TABLE = "description";
	protected const string ID = "descriptionID";
}
