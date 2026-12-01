<?php
require __DIR__ . '/_visible.php';
/** @var Playlist $playlist set by _visible.php */
Api::json(SongController::hydrate($playlist->getSongIDs()));
