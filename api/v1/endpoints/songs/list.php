<?php
Api::requireAccess();
Api::json(SongController::getList(...Api::listOptions(SongController::class)));
