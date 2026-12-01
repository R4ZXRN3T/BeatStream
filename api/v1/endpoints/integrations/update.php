<?php
$auth = Api::requireAccess();
$service = require __DIR__ . '/_service.php';
$enabled = Api::bool('enabled') ?? Api::error("Missing required parameter: enabled");

if (!IntegrationController::setEnabled($auth["userID"], $service, $enabled)) Api::error("$service is not connected", 404);
Api::success($enabled ? "Scrobbling to $service enabled" : "Scrobbling to $service disabled");
