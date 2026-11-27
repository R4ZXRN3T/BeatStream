<?php
Api::requireAccess();
if (!SongController::incrementPlaycount(Api::param())) Api::error("Song not found", 404);
Api::success("Playcount incremented");
