<?php
Api::requireAccess();
Api::json(ArtistController::getRandom(Api::randomLimit(3)));
