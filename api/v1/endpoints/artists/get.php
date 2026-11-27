<?php
Api::requireAccess();
Api::json(ArtistController::getByID(Api::param()) ?? Api::error("Artist not found", 404));
