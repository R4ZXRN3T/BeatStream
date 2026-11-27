<?php
Api::requireAccess();
Api::json(AlbumController::getList(...Api::listOptions(AlbumController::class)));
