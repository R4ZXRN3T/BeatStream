<?php
$auth = Api::requireAccess();
Api::json(ApiController::getUserApiKeys($auth["userID"]));
