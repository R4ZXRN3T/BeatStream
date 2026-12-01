<?php
// Starts a chunked upload, see UploadController
$auth = Api::requireLogin();

$name = Api::string('name', true);
$size = Api::int('size', true);

Api::json(UploadController::create($auth['userID'], $name, $size), 201);
