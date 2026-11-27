<?php
Api::requireAccess();
Api::json(AlbumController::search(Api::string('query') ?? '', ...Api::listOptions(AlbumController::class)));
