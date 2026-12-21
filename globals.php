<?php
$GLOBALS['PROJECT_ROOT'] = '';
$GLOBALS['PROJECT_ROOT_DIR'] = $_SERVER['DOCUMENT_ROOT'] . $GLOBALS['PROJECT_ROOT'];
/**
 * Uploaded media (images/, audio/). Must not be reachable over HTTP, files are only delivered through the API.
 * Docker mounts it outside the web root, see compose.yaml. Defaults to data/ in the project (blocked by data/.htaccess).
 */
$GLOBALS['DATA_DIR'] = rtrim(getenv('BEATSTREAM_DATA_DIR') ?: __DIR__ . '/data', '/\\');
$GLOBALS['REQUIRES_ACCESS'] = false;
$GLOBALS['ADMIN_REQUIRES_ACCESS'] = true;

/**
 * Whether visitors can create an account themselves (POST /auth/signup, account/signup.php).
 * BEATSTREAM_ALLOW_REGISTRATION=0 (or false/no/off) turns it off. Admins can still create users (POST /users).
 */
function registrationEnabled(): bool
{
	$value = getenv('BEATSTREAM_ALLOW_REGISTRATION');
	if ($value === false || trim($value) === '') return true;
	return filter_var(trim($value), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;
}

function includeComponent($componentPath, $variables = []): void
{
	$fullPath = $GLOBALS['PROJECT_ROOT_DIR'] . '/components/' . $componentPath;
	if (file_exists($fullPath)) {
		extract($variables);
		require_once $fullPath;
	} else {
		echo "Component not found: " . htmlspecialchars($componentPath);
	}
}

enum ControllerType: string
{
	case DATABASE = 'Database.php';
	case BASE_CONTROLLER = 'BaseController.php';
	case TEXT_CONTROLLER = 'TextController.php';
	case DESCRIPTION_CONTROLLER = 'DescriptionController.php';
	case LYRICS_CONTROLLER = 'LyricsController.php';
	case IMAGE_CONTROLLER = 'ImageController.php';
	case AUDIO_CONTROLLER = 'AudioController.php';
	case SONG_CONTROLLER = 'SongController.php';
	case ARTIST_CONTROLLER = 'ArtistController.php';
	case ALBUM_CONTROLLER = 'AlbumController.php';
	case PLAYLIST_CONTROLLER = 'PlaylistController.php';
	case PLAY_CONTROLLER = 'PlayController.php';
	case LABEL_CONTROLLER = 'LabelController.php';
	case USER_CONTROLLER = 'UserController.php';
	case API_CONTROLLER = 'ApiController.php';
	case UPLOAD_CONTROLLER = 'UploadController.php';
	case INTEGRATION_CONTROLLER = 'IntegrationController.php';
	case HTTP_CLIENT = 'HttpClient.php';
	case LISTENBRAINZ = 'ListenBrainz.php';
	case LAST_FM = 'LastFm.php';
	case HISTORY_CONTROLLER = 'HistoryController.php';
	case RECOMMENDATION_CONTROLLER = 'RecommendationController.php';
}

enum ObjectType: string
{
	case SONG = 'Song.php';
	case ARTIST = 'Artist.php';
	case ALBUM = 'Album.php';
	case PLAYLIST = 'Playlist.php';
	case LABEL = 'Label.php';
	case USER = 'User.php';
	case IMAGE = 'Image.php';
	case AUDIO = 'Audio.php';
}

function includeController(ControllerType $controller): void
{
	$fullPath = $GLOBALS['PROJECT_ROOT_DIR'] . '/controller/' . $controller->value;
	if (file_exists($fullPath)) {
		require_once $fullPath;
	} else {
		echo "Controller not found: " . htmlspecialchars($controller->value);
	}
}

function includeObject(ObjectType $object): void
{
	$fullPath = $GLOBALS['PROJECT_ROOT_DIR'] . '/objects/' . $object->value;
	if (file_exists($fullPath)) {
		require_once $fullPath;
	} else {
		echo "Object not found: " . htmlspecialchars($object->value);
	}
}

/**
 * Cryptographically secure random hex string with 2 * $bytes characters, e.g. for API keys and file names.
 */
function randomHex(int $bytes): string
{
	try {
		return bin2hex(random_bytes($bytes));
	} catch (Random\RandomException $e) {
		// Only happens if the OS provides no secure random source
		throw new RuntimeException("No secure random source available: " . $e->getMessage(), 0, $e);
	}
}
