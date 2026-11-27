<?php
Api::requireAccess();
Api::json(PlaylistController::search(Api::string('query') ?? '', ...Api::listOptions(PlaylistController::class)));
