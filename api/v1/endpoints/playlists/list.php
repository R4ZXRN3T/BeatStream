<?php
Api::requireAccess();
Api::json(PlaylistController::getList(...Api::listOptions(PlaylistController::class)));
