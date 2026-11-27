<?php
// PHP only parses multipart bodies of POST requests itself, PATCH uploads need request_parse_body()
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && Api::$body === null && str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
	try {
		[$_POST, $_FILES] = request_parse_body();
	} catch (RequestParseBodyException $e) {
		Api::error("Invalid multipart body: " . $e->getMessage());
	}
}

require __DIR__ . '/_owner.php';

// Every field is optional, omitted fields keep their current value
$name = Api::string('name') ?? $playlist->getName();
$songIDs = Api::input('songIDs') === null ? $playlist->getSongIDs() : Api::intList('songIDs');
$imageFile = Api::file('image');
$imageID = Api::int('imageID');
$removeImage = Api::bool('removeImage', false);

if ($imageFile === null && $imageID !== null && !ImageController::idExists($imageID)) Api::error("Image not found", 404);
foreach ($songIDs as $songID) {
	if (!SongController::idExists($songID)) Api::error("Song $songID not found", 404);
}

if ($imageFile !== null) $imageID = ImageController::insertImage($imageFile);
elseif ($imageID === null) $imageID = $removeImage ? null : $playlist->getImageID();

try {
	PlaylistController::updatePlaylist(new Playlist(
		$playlist->getPlaylistID(), $name, $songIDs, 0, 0, $imageID, $playlist->getCreatorID(), null
	));
} catch (Throwable $e) {
	if ($imageFile !== null && $imageID !== $playlist->getImageID()) ImageController::deleteIfUnused($imageID);
	throw $e;
}

Api::success("Playlist updated successfully", 200, ["playlistID" => $playlist->getPlaylistID(), "imageID" => $imageID]);
