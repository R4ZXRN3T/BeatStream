<?php
Api::requireAccess();
Api::json(LabelController::getByID(Api::param()) ?? Api::error("Label not found", 404));
