<?php
Api::requireAccess();

$lyricsID = Api::param();
$lyrics = LyricsController::getText($lyricsID) ?? Api::error("Lyrics not found", 404);
Api::json(["lyricsID" => $lyricsID, "lyrics" => $lyrics, "synced" => LyricsController::isSynced($lyrics)]);
