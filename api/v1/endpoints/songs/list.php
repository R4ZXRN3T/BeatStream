<?php
$auth = Api::requireAccess();
if (($forYou = Api::forYou($auth)) !== null) Api::json(RecommendationController::forYouSongs(...$forYou));
Api::json(SongController::getList(...Api::listOptions(SongController::class, allowForYou: true)));
