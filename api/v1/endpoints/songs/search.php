<?php
Api::requireAccess();
Api::json(SongController::search(Api::string('query') ?? '', ...Api::listOptions(SongController::class)));
