<?php
$auth = Api::requireAccess();
if (($forYou = Api::forYou($auth)) !== null) {
	Api::json(RecommendationController::forYouAlbums(...$forYou, includeSingles: Api::bool('includeSingles', true)));
}
Api::json(AlbumController::getList(...Api::listOptions(AlbumController::class, allowForYou: true)));
