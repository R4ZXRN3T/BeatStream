<?php
$auth = Api::requireAccess();
if (($forYou = Api::forYou($auth)) !== null) Api::json(RecommendationController::forYouArtists(...$forYou));
Api::json(ArtistController::getList(...Api::listOptions(ArtistController::class, allowForYou: true)));
