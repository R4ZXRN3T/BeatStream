<?php
$auth = Api::requireAccess();
Api::json(PlaylistController::getRandomVisible($auth["userID"], Api::randomLimit(3)));
