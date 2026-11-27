<?php
Api::requireAccess();
Api::json(ArtistController::getList(...Api::listOptions(ArtistController::class)));
