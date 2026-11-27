<?php
Api::requireAccess();
Api::json(SongController::getByID(Api::param()) ?? Api::error("Song not found", 404));
