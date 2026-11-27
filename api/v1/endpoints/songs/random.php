<?php
Api::requireAccess();
Api::json(SongController::getRandom(Api::randomLimit(20)));
