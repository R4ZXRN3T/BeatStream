<?php
Api::requireAccess();
Api::json(ArtistController::search(Api::string('query') ?? '', ...Api::listOptions(ArtistController::class)));
