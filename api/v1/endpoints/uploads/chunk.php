<?php
// One chunk of a chunked upload: PUT /uploads/{id}?index=N with the raw bytes as body (application/octet-stream)
$auth = Api::requireLogin();

$upload = UploadController::get(Api::param(), $auth['userID']) ?? Api::error("Upload not found or expired", 404);
$index = Api::int('index', true);
$length = isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] !== '' ? (int)$_SERVER['CONTENT_LENGTH'] : null;

Api::json(UploadController::writeChunk($upload, $index, fopen('php://input', 'rb'), $length));
