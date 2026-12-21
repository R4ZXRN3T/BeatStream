<?php
$auth = Api::requireAccess();
if (($forYou = Api::forYou($auth)) !== null) Api::json(RecommendationController::forYouAlbums(...$forYou));
Api::json(AlbumController::getList(...Api::listOptions(AlbumController::class)));
