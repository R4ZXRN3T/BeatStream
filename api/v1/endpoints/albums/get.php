<?php
Api::requireAccess();
Api::json(AlbumController::getByID(Api::param()) ?? Api::error("Album not found", 404));
