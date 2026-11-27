<?php
Api::requireAdmin();
$id = Api::param();
if (!SongController::idExists($id)) Api::error("Song not found", 404);
SongController::deleteSong($id);
Api::success("Song deleted successfully");
