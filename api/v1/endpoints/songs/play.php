<?php
/** Optional albumID: the album the song was played from, see PlayController::recordPlay(). */
$auth = Api::requireAccess();
$songID = Api::param();
if (!SongController::idExists($songID)) Api::error("Song not found", 404);
PlayController::recordPlay($songID, $auth["userID"], Api::id('albumID'));
Api::success("Play recorded");
