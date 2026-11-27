<?php
Api::requireAccess();
Api::json(LabelController::search(Api::string('query') ?? '', ...Api::listOptions(LabelController::class)));
