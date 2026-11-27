<?php
Api::requireAccess();
Api::json(LabelController::getList(...Api::listOptions(LabelController::class)));
