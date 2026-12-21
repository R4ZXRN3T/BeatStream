<?php
require_once __DIR__ . '/router.php';

$router = new Router('/api/v1');

// Songs
$router->get('/songs', 'songs/list.php');
$router->post('/songs', 'songs/create.php');
$router->get('/songs/random', 'songs/random.php');
$router->get('/songs/search', 'songs/search.php');
$router->get('/songs/{id}', 'songs/get.php');
$router->patch('/songs/{id}', 'songs/update.php');
$router->delete('/songs/{id}', 'songs/delete.php');
$router->get('/songs/{id}/album', 'songs/album.php');
$router->get('/songs/{id}/albums', 'songs/albums.php');
$router->post('/songs/{id}/listen', 'songs/listen.php');
$router->post('/songs/{id}/play', 'songs/play.php');

// Albums
$router->get('/albums', 'albums/list.php');
$router->post('/albums', 'albums/create.php');
$router->get('/albums/random', 'albums/random.php');
$router->get('/albums/search', 'albums/search.php');
$router->get('/albums/{id}', 'albums/get.php');
$router->patch('/albums/{id}', 'albums/update.php');
$router->delete('/albums/{id}', 'albums/delete.php');
$router->get('/albums/{id}/songs', 'albums/songs.php');

// Artists
$router->get('/artists', 'artists/list.php');
$router->post('/artists', 'artists/create.php');
$router->get('/artists/random', 'artists/random.php');
$router->get('/artists/search', 'artists/search.php');
$router->get('/artists/{id}', 'artists/get.php');
$router->patch('/artists/{id}', 'artists/update.php');
$router->delete('/artists/{id}', 'artists/delete.php');
$router->get('/artists/{id}/albums', 'artists/albums.php');
$router->get('/artists/{id}/songs', 'artists/songs.php');

// Playlists
$router->get('/playlists', 'playlists/list.php');
$router->post('/playlists', 'playlists/create.php');
$router->get('/playlists/random', 'playlists/random.php');
$router->get('/playlists/search', 'playlists/search.php');
$router->get('/playlists/{id}', 'playlists/get.php');
$router->delete('/playlists/{id}', 'playlists/delete.php');
$router->patch('/playlists/{id}', 'playlists/update.php');
$router->get('/playlists/{id}/songs', 'playlists/songs.php');
$router->post('/playlists/{id}/songs', 'playlists/add_song.php');
$router->delete('/playlists/{id}/songs/{songID}', 'playlists/remove_song.php');

// Labels
$router->get('/labels', 'labels/list.php');
$router->post('/labels', 'labels/create.php');
$router->get('/labels/search', 'labels/search.php');
$router->get('/labels/{id}', 'labels/get.php');
$router->patch('/labels/{id}', 'labels/update.php');
$router->delete('/labels/{id}', 'labels/delete.php');
$router->get('/labels/{id}/albums', 'labels/albums.php');

// Users
$router->get('/users', 'users/list.php');
$router->post('/users', 'users/create.php');
$router->get('/users/search', 'users/search.php');
$router->get('/users/{id}', 'users/get.php');
$router->patch('/users/{id}', 'users/update.php');
$router->delete('/users/{id}', 'users/delete.php');
$router->get('/users/{id}/playlists', 'users/playlists.php');
$router->patch('/users/{id}/access', 'users/setAccess.php');
$router->patch('/users/{id}/admin', 'users/setAdmin.php');

// Authentication
$router->post('/auth/login', 'auth/login.php');
$router->post('/auth/logout', 'auth/logout.php');
$router->post('/auth/signup', 'auth/signup.php');
$router->get('/auth/me', 'auth/me.php');
$router->patch('/auth/me', 'auth/update.php');

// API keys
$router->get('/api-keys', 'api_keys/list.php');
$router->post('/api-keys', 'api_keys/create.php');
$router->delete('/api-keys', 'api_keys/delete.php');

// Scrobbling services (ListenBrainz, Last.fm), see IntegrationController
$router->get('/integrations', 'integrations/list.php');
$router->patch('/integrations', 'integrations/update.php');
$router->delete('/integrations', 'integrations/delete.php');
$router->put('/integrations/listenbrainz', 'integrations/listenbrainz.php');
$router->get('/integrations/lastfm/authorize', 'integrations/lastfm_authorize.php');
$router->put('/integrations/lastfm', 'integrations/lastfm.php');

// Long texts (songs reference lyrics by lyricsID, albums/artists/labels descriptions by descriptionID)
$router->get('/lyrics/{id}', 'lyrics/get.php');
$router->get('/descriptions/{id}', 'descriptions/get.php');

// Chunked uploads of large files, used instead of a file field by sending <field>Upload=<uploadID> (see UploadController)
$router->post('/uploads', 'uploads/create.php');
$router->put('/uploads/{id}', 'uploads/chunk.php');
$router->delete('/uploads/{id}', 'uploads/delete.php');

// Recommendations (RecommendationController). The discover lists use sortBy=forYou of the list endpoints.
$router->get('/recommendations/quick-picks', 'recommendations/quick_picks.php');
$router->get('/recommendations/mixes', 'recommendations/mixes.php');
$router->get('/recommendations/mix', 'recommendations/mix.php');
$router->get('/recommendations/radio', 'recommendations/radio.php');
$router->get('/recommendations/status', 'recommendations/status.php');
$router->get('/recommendations/not-interested', 'recommendations/not_interested_list.php');
$router->post('/recommendations/not-interested', 'recommendations/not_interested_add.php');
$router->delete('/recommendations/not-interested', 'recommendations/not_interested_remove.php');

// Listening history (HistoryController). Admins can pass userID to manage another user's history.
$router->get('/history', 'history/list.php');
$router->delete('/history', 'history/delete.php');
$router->delete('/history/skips', 'history/delete_skips.php');

// Audio (files are only reachable through these endpoints, songs reference them by audioID)
$router->get('/audio/{id}', 'audio/get.php');
$router->get('/audio/{id}/download', 'audio/download.php');
$router->get('/audio/{id}/info', 'audio/info.php');
$router->get('/audio/{id}/analysis', 'audio/analysis.php');

// Images (everything else references them by imageID)
$router->get('/images/{id}', 'images/get.php');
$router->get('/images/{id}/download', 'images/download.php');
