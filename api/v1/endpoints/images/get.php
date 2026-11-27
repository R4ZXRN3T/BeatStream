<?php
/** ?size=large (default, webp 640px) | thumbnail (webp 80px) | jpeg (max 1200px) | original (png, songs and albums only) */
Api::requireAccess();

$size = ImageSize::tryFrom(strtolower(Api::string('size') ?? 'large'))
	?? Api::error("Invalid size parameter. Allowed: " . implode(", ", array_map(fn($s) => $s->value, ImageSize::cases())));
$image = ImageController::getImage(Api::param()) ?? Api::error("Image not found", 404);
$path = ImageController::getFilePath($image, $size) ?? Api::error("Image is not available in size '$size->value'", 404);

$extension = pathinfo($path, PATHINFO_EXTENSION);
Api::sendFile($path, $size->mimeType(), ($download ?? false) ? "image-{$image->getImageID()}.$extension" : null);
