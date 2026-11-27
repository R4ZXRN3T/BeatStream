<?php
Api::requireAccess();
Api::json(PlaylistController::getRandom(Api::randomLimit(3)));
