<?php
// Cancels a chunked upload
$auth = Api::requireLogin();

$upload = UploadController::get(Api::param(), $auth['userID']) ?? Api::error("Upload not found or expired", 404);
UploadController::delete($upload['uploadID']);

Api::success("Upload deleted");
