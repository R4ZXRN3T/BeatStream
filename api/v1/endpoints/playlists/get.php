<?php
Api::requireAccess();
Api::json(PlaylistController::getByID(Api::param()) ?? Api::error("Playlist not found", 404));
