<?php
Api::requireAccess();
Api::json(AlbumController::getRandom(Api::randomLimit(3)));
