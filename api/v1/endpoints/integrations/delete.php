<?php
$auth = Api::requireAccess();
$service = require __DIR__ . '/_service.php';

if (!IntegrationController::disconnect($auth["userID"], $service)) Api::error("$service is not connected", 404);
Api::success("$service disconnected");
