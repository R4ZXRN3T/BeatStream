# BeatStream architecture

How the backend is put together and how to operate it. Related documents:

- [`DOCUMENTATION.md`](DOCUMENTATION.md): REST API reference (endpoints, parameters, data models)
- [`DATABASE.md`](DATABASE.md): database schema
- [`FRONTEND.md`](FRONTEND.md): pages, JavaScript components and the player
- [`RECOMMENDATIONS.md`](RECOMMENDATIONS.md): recommendations, the analyzer, plays, skips and history
- [`INSTALL.md`](INSTALL.md): installation, Docker setup, deployment and backups

## Directory layout

| Path                               | What                                                                                               |
|------------------------------------|----------------------------------------------------------------------------------------------------|
| `index.php`                        | Home page                                                                                          |
| `account/`                         | Login, sign up, profile, settings, listening history pages                                         |
| `admin/`                           | Admin area: `view/` (tables of every entity), `add/` (create forms), `blocked.php`                 |
| `create/`                          | Forms to create songs, albums, artists and playlists, edit playlists; `releaseForm.js`             |
| `discover/`                        | Discover lists for songs, albums, artists, playlists                                               |
| `search/`                          | Search page                                                                                        |
| `view/`                            | Detail pages for song, album, artist, playlist, label                                              |
| `components/`                      | Shared PHP includes (`topBar.php`, `sidebar.php`, `player.php`, admin bars), HTML templates, JS    |
| `api/v1/`                          | REST API: front controller, router, routes, `Api.php` helpers, `endpoints/<resource>/<action>.php` |
| `controller/`                      | Business logic and SQL, one static class per entity or concern                                     |
| `objects/`                         | Immutable value objects (`Song`, `Album`, ...) and the `ImageSize` / `AudioFormat` enums           |
| `database/`                        | `migrate.php`, `Migrator.php` and the versioned `migrations/`                                      |
| `data/`                            | Default data directory (media, uploads, dev database files). Never served, see `data/.htaccess`    |
| `docker/`                          | Image configuration: `php/` (entrypoints, ini, FPM pools), `nginx/`, `analyzer/` (Python service)  |
| `tools/`                           | CLI tools: `analyze_audio.php`, `cleanup_media.php`, `backup.sh`, `bulk_import.mjs`                |
| `assets/`                          | Bundled fonts, icons and images                                                                    |
| `docs/`                            | This documentation                                                                                 |
| `globals.php`                      | Auto-prepended bootstrap: paths, `includeController()`, `includeComponent()`, enums                |
| `dbConnection.php`                 | `DBConn`: the shared PDO connection, configured from `DB_*`                                        |
| `converter.php`                    | `Converter`: ffmpeg/ffprobe/fpcalc wrapper (conversion, analysis, fingerprints)                    |
| `cleanupJob.php`                   | Periodic cleanup job (CLI)                                                                         |
| `blocked.php`                      | "Access denied" page for users without access                                                      |
| `mainStyle.css`, `playerStyle.css` | Global styles and player styles                                                                    |
| `addMenuContent.js`                | Three-dot menus of song cards and the player (download, add to playlist, view album)               |
| `.htaccess`                        | Apache: clean URLs (`/foo.php` -> `/foo`) and static file caching                                  |
| `beatstream.nginx.conf`            | nginx equivalent of the `.htaccess` files, reference for manual installs                           |
| `Dockerfile`                       | Targets `base`, `dev`, `build`, `prod` (release image, nginx + PHP-FPM in one container)           |
| `compose.yaml`                     | Development stack: `nginx`, `php`, `postgres` (pgvector), `analyzer`                               |
| `compose.prod.yaml`                | Production stack with the release images                                                           |
| `docker-bake.hcl`                  | Builds and pushes `beatstream` (amd64 + arm64) and `beatstream-analyzer` (amd64)                   |
| `composer.json`                    | Required PHP extensions (`pdo_pgsql`, `fileinfo`, `zip`, `sodium`, `ctype`)                        |
| `.env.example`                     | Every setting that compose reads from `.env`                                                       |
| `.editorconfig`                    | Tabs, LF, UTF-8, final newline                                                                     |

## Request lifecycle

### Web server

nginx (or Apache) serves static files directly and hands `.php` files to PHP-FPM. There are three nginx configs with
the same routing:

| File                     | Used by                                                                                    |
|--------------------------|--------------------------------------------------------------------------------------------|
| `docker/nginx/dev.conf`  | `nginx` container of `compose.yaml`, PHP in the `php` container (`php:9000`), no caching   |
| `docker/nginx/prod.conf` | Release image, PHP-FPM on `127.0.0.1:9000`, gzip, open file cache, rate limits, `/healthz` |
| `beatstream.nginx.conf`  | Reference for manual installs                                                              |

The routing, in order:

1. `GET`/`HEAD` requests for `/foo/index.php` and `/foo/bar.php` get a relative 301 to `/foo/` and `/foo/bar`
   (`map $request_uri`, never below `/api/`). `absolute_redirect off` keeps scheme and port behind proxies.
2. Internals return 404 (dev and prod configs): `data/`, `backups/`, `vendor/`, `docker/`, `database/`, `tools/`,
   `controller/`, `objects/`, `docs/`, `api/v1/endpoints/`, `Api.php`, `router.php`, `routes.php`, `globals.php`,
   `dbConnection.php`, `converter.php`, `cleanupJob.php`, compose files, `*.md` and dotfiles.
3. `/foo/bar` is served from `/foo/bar.php` if that file exists (`try_files $uri $uri/ @extensionless_php`).
4. Everything below `/api/v1/` that is not a file goes to `/api/v1/index.php` (same as `api/v1/.htaccess`).

The release image generates `/etc/nginx/beatstream/http.conf` and `php-limits.conf` on every start with
`docker/nginx/beatstream-nginx-config.sh`: `set_real_ip_from` for the trusted proxies, a `limit_req` zone for all PHP
requests and a second zone keyed only for `/api/v1/auth/login` and `/auth/signup`. Over the limit, nginx answers 429
with a JSON error. Static files are not limited.

### globals.php

PHP-FPM prepends `globals.php` to every request (`php_admin_value[auto_prepend_file]` in
`docker/php/fpm-pool.*.conf`; set on the pool, not in php.ini, so CLI scripts are not affected). It sets:

- `$GLOBALS['PROJECT_ROOT']`: URL prefix of the app, `''` (the app runs at the web root).
- `$GLOBALS['PROJECT_ROOT_DIR']`: `DOCUMENT_ROOT . PROJECT_ROOT`, the base for all includes.
- `$GLOBALS['DATA_DIR']`: `BEATSTREAM_DATA_DIR` or `<project>/data`.
- `$GLOBALS['REQUIRES_ACCESS']` / `ADMIN_REQUIRES_ACCESS`: defined, but not read anywhere.
- `registrationEnabled()`: reads `BEATSTREAM_ALLOW_REGISTRATION`.
- `includeComponent($path, $variables)`: `extract()`s the variables and `require_once`s `components/$path`.
- `enum ControllerType` / `enum ObjectType`: one case per file in `controller/` and `objects/`. Code loads them with
  `includeController(ControllerType::SONG_CONTROLLER)` / `includeObject(ObjectType::SONG)`. A new controller needs a
  case here.
- `randomHex($bytes)`: secure random hex string for file names, API keys and state tokens.

CLI scripts (`cleanupJob.php`, `tools/*.php`, `database/migrate.php`) `require_once` `globals.php` themselves and
reset `PROJECT_ROOT_DIR` to their own directory, because `DOCUMENT_ROOT` is empty on the CLI.

### Pages

The PHP pages are shells. They render the layout with `includeComponent('topBar.php')`, `sidebar.php`, `player.php`
and HTML templates, and never touch the database. `topBar.php` loads `components/api.js`, and everything else is
fetched from the API in the browser (see [`FRONTEND.md`](FRONTEND.md)).

Access to pages is therefore checked client-side: `Api.requireAccess()` in `components/api.js` calls
`GET /api/v1/auth/me` and redirects to `account/login.php` (not logged in), `blocked.php` (no `hasAccess`) or
`admin/blocked.php` (`{admin: true}` and not an admin). The real enforcement is in the API, which every page needs
for its data.

### API

```
api/v1/index.php -> router.php (Router) -> routes.php -> endpoints/<resource>/<action>.php -> controller/*
```

- `index.php` loads `globals.php` if it was not prepended, builds the router from `routes.php` and registers an
  autoloader that maps class names to `ControllerType` / `ObjectType` (`ImageSize` -> `Image.php`,
  `AudioFormat` -> `Audio.php`). Endpoints therefore never include controllers themselves.
- `Router::dispatch()` treats `HEAD` as `GET`, accepts `X-HTTP-Method-Override: PUT|PATCH|DELETE` on `POST`, strips
  the `/api/v1` prefix and matches the routes in registration order. `{name}` matches only a 7 character ID or an
  alias from `PARAMETER_ALIASES` (`LM` = the caller's Liked Music). IDs are lowercased. A path that matches with
  another method gives 405 with `Allow`.
- JSON bodies, and form-encoded bodies of non-`POST` requests, are parsed into `Api::$body`. Route parameters go into
  `Api::$params`. Then the endpoint file is `require`d.
- Exceptions become `{"success": false, "error": ...}`: `ApiException` with its status, `InvalidArgumentException`
  400, `PDOException` 409 (unique or foreign key violation), 400 (check constraint) or 500, anything else 500.
  The last two are unexpected (`Router::unexpectedError()`): the exception with its stack trace is logged
  (`error_log()`, i.e. `docker logs`) under an 8 character reference, the response only contains a generic message and
  that reference. The exception's message is added only if `display_errors` is on (development,
  `docker/php/php.dev.ini`), in production it could reveal queries, table names or file paths.

`api/v1/Api.php` holds the helpers every endpoint uses:

| Group     | Helpers                                                                                                                                         |
|-----------|-------------------------------------------------------------------------------------------------------------------------------------------------|
| Responses | `json()`, `success()`, `error()` (throws `ApiException`), `sendFile()`                                                                          |
| Auth      | `currentUser()`, `requireLogin()`, `requireAccess()`, `requireAdmin()`, `requireArtistOrAdmin()`                                                |
| Input     | `input()` (body, then `$_POST`, then `$_GET`), `has()`, `string()`, `int()`, `bool()`, `date()`, `id()`, `idList()`, `text()`, `optionalText()` |
| Files     | `file()` (also resolves `<field>Upload=<uploadID>`), `updatedImageID()`, `parseMultipartBody()`                                                 |
| Lists     | `listOptions()` (validated `sortBy`, `sortOrder`, `limit`, `offset`), `forYou()`, `randomLimit()`                                               |

Endpoint files starting with `_` (`playlists/_owner.php`, `_visible.php`, `integrations/_service.php`,
`recommendations/_user.php`) are shared checks that other endpoints `require`.

### Sessions and API keys

`Api::currentUser()` resolves the caller once per request:

1. An API key from `X-API-Key`, `Authorization: Bearer <key>` or the `api_key` parameter. Keys are 64 hex characters
   (`ApiController::createApiKey()`), stored as they are in `api_key`, and expire after 30 days unless `canExpire`
   is false. An invalid or expired key is a 401, even if a session exists. Admin rights need `adminAccess` on the key
   and `isAdmin` on the user.
2. Otherwise the PHP session. It is opened with `read_and_close`, so a long request (audio streaming) does not hold
   the session lock. Every 5 minutes it is reopened for writing (`keepSessionAlive()`), otherwise the garbage
   collector would delete it `session.gc_maxlifetime` (30 days) after login. Only `auth/login.php`, `auth/logout.php`
   and the Last.fm endpoints write to the session. Login calls `session_regenerate_id(true)`.

The result is `{user, userID, hasAccess, isAdmin, viaApiKey}`. The user row is read on every request, so removing
access or admin rights takes effect immediately. Passwords are hashed with Argon2id (bcrypt if Argon2 is missing) and
rehashed on login when the algorithm changes (`UserController::verifyPassword()`).

## Controllers and objects

### Database

`controller/Database.php` is a static wrapper around the single PDO connection of `DBConn` (`dbConnection.php`,
`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, real prepared statements, UTF-8).

- `fetchAll()`, `fetchOne()`, `fetchIDs()` (first column as strings), `execute()` (affected rows). Parameters are
  positional `?`; their PDO type is inferred (bool, int, null, string).
- Identifiers in SQL are unquoted, so PostgreSQL returns them in lower case. `fetchAll()` maps result keys back to
  camelCase with `COLUMN_NAMES`. Every new camelCase column or alias must be added there.
- `transaction($callback)`: nested calls join the outermost transaction, so controllers can call each other
  (`deleteUser` -> `deleteArtist` -> `deleteSong`). `afterCommit($task)` defers work, usually deleting files, until
  the outermost transaction commits; it is dropped on rollback.
- `generateID($table, $column)`: random 7 character ID from `[0-9a-z]` (`random_int`), retried until unused.
  Only `plays` uses a sequence. `isValidID()` accepts upper case, `normalizeID()` lowercases.
- `orderBy()` puts NULLs first ascending and last descending, `placeholders($n)` builds `?,?,?`.

### BaseController

Entity controllers (`Song`, `Album`, `Artist`, `Playlist`, `Label`, `User`) extend `BaseController` and set
`TABLE`, `ID`, `SORT_COLUMNS` (public sort key -> SQL), `DEFAULT_SORT`, optional `SORT_JOINS` and `RANDOM_WHERE`.
Every read has two steps:

1. `selectIDs()` selects the primary keys with filter, sort (`ORDER BY <sort>, <id>`), `LIMIT` and `OFFSET`.
2. `hydrate($ids)` loads those rows plus related data with a few `IN (...)` queries and builds objects in the same
   order.

`getList()`, `search()`, `getRandom()`, `getByID()` and `idExists()` are built on that. `search()` splits the query
into words; every word must match (`AND`), and `searchCondition($word)` of the subclass decides which fields it may
match. Helpers: `indexBy()`, `groupBy()`, `like()` (escaped `ILIKE` pattern), `assertIDsExist()`, `uniqueIDs()`.

Writes are `insertX()`, `updateX()`, `deleteX()` static methods that run in `Database::transaction()`, validate
referenced IDs and throw `InvalidArgumentException` for bad input. Deletes clean up what depends on the row (album
links, playlist entries, unused images and audio, play counts) through the other controllers.

`TextController` (base of `LyricsController` and `DescriptionController`) stores long texts in their own tables, so
entity rows only hold a `lyricsID` / `descriptionID`.

### Objects

`objects/` holds `readonly` classes (`Song`, `Album`, `Artist`, `Playlist`, `Label`, `User`, `Image`, `Audio`,
`AudioAnalysis`). Most implement `JsonSerializable`, and the API returns them directly. `User::toArray()` never
includes the password hash; email and recommendation settings are only included for the user themselves or an admin.
`objects/Image.php` defines `enum ImageSize`, `objects/Audio.php` defines `enum AudioFormat` (directory, DB column,
MIME type, Opus bitrate and fallback order per format).

### Controller overview

| Controller                 | Responsibility                                                               |
|----------------------------|------------------------------------------------------------------------------|
| `BaseController`           | Shared list/search/random/hydrate logic                                      |
| `Database`                 | Query helpers, transactions, ID generation                                   |
| `SongController`           | Songs, artist credits, audio replacement, notifying the analyzer             |
| `AlbumController`          | Albums, track lists, album length and single flag (`recalculate()`)          |
| `ArtistController`         | Artists, link to a user account, `activeSince`                               |
| `PlaylistController`       | Playlists, Liked Music (`kind = 'likes'`), visibility of private playlists   |
| `LabelController`          | Record labels                                                                |
| `UserController`           | Accounts, password hashing, access/admin flags, deleting users               |
| `ApiController`            | API keys                                                                     |
| `TextController`           | Base class for long texts                                                    |
| `LyricsController`         | Lyrics (plain text or LRC, `isSynced()`)                                     |
| `DescriptionController`    | Descriptions of albums, artists and labels                                   |
| `ImageController`          | Image upload, libvips conversion, dedup, deleting unused images              |
| `AudioController`          | Audio rows, format regeneration, loudness/waveform, fingerprint duplicates   |
| `UploadController`         | Chunked uploads                                                              |
| `PlayController`           | Listens, plays, skips, play counts                                           |
| `HistoryController`        | Listening history, "not interested"                                          |
| `RecommendationController` | Taste, quick picks, mixes, radio, `sortBy=forYou` (see `RECOMMENDATIONS.md`) |
| `IntegrationController`    | Scrobbling connections, token encryption, scrobble queue                     |
| `ListenBrainz`, `LastFm`   | Clients for the two scrobbling APIs                                          |
| `HttpClient`               | Minimal HTTP client (PHP streams) and `ScrobbleException`                    |

## Media pipeline

### Storage layout

Media lives below the data directory (`$GLOBALS['DATA_DIR']`, `/srv/beatstream/data` in Docker), never below the web
root in Docker. The database only stores bare file names, the directory comes from the size or format. The
entrypoints create these directories and `chown` them to `www-data`.

| Directory                                  | Content                                                                 |
|--------------------------------------------|-------------------------------------------------------------------------|
| `images/large/`                            | WebP, at most 640 px, quality 80                                        |
| `images/thumbnail/`                        | WebP, at most 80 px                                                     |
| `images/jpeg/`                             | JPEG, at most 640 px, quality 90, transparency on white                 |
| `images/original/`                         | Lossless PNG, at most 9000 px, ICC profile kept (song and album covers) |
| `audio/flac/`                              | FLAC Max: original bit depth and sample rate                            |
| `audio/flac-normal/`                       | FLAC at most 16 bit / 44.1 kHz, only if the original is above that      |
| `audio/opus/`, `opus-medium/`, `opus-low/` | Opus VBR 128, 80 and 32 kbps                                            |
| `uploads/<uploadID>/`                      | Chunked uploads in progress                                             |

File names are `randomHex(12)` plus the extension. All files of one upload share the base name.

### Images

`ImageController::insertImage($file, $keepOriginal)`:

1. SHA-256 of the upload. If a row with that hash exists, its ID is returned. If the existing row has no original
   but one is requested, the row is upgraded with new files instead.
2. If `$keepOriginal`, the PNG original is started in the background (`proc_open`), since it is the slowest output.
3. `vips thumbnail` decodes the upload once into a 640 px sRGB intermediate (`.v` file): EXIF rotation, first frame
   of animations, colour profile conversion. A failure here means an invalid image (400).
4. Large, thumbnail and JPEG are made from the intermediate with metadata stripped (`keep=none`).
5. A 64 bit difference hash (dHash, 9x8 grayscale) is stored as `pHash`. `hashDistance()` exists but nothing uses it
   yet; deduplication is by SHA-256 only.
6. The row is inserted. On any error, every written file is deleted.

`vips` runs without a shell. Upload decoding sets `VIPS_BLOCK_UNTRUSTED=1`, which blocks loaders that libvips does
not consider safe (ImageMagick, SVG, PDF, ...). `deleteIfUnused()` removes the row and, after commit, the files once
no `song`, `album`, `users`, `playlist`, `artist` or `label` row references the image.

### Audio

`AudioController::insertAudio()` calls `Converter::uploadAudio()` (`converter.php`):

1. The extension must be in the allowed list and lossless (`LOSSLESS_EXTENSIONS`). Lossy uploads are rejected.
2. ffmpeg converts the upload to FLAC Max (`-map 0:a:0`, metadata removed, compression level 5).
3. All other formats are made from the FLAC Max file at the same time (one ffmpeg process each). FLAC Normal uses
   the soxr resampler and triangular dither; it is skipped (`NULL`) if the original is not above 16 bit / 44.1 kHz.
4. `Converter::analyze()` runs one ffmpeg pass with `ebur128` (integrated loudness in LUFS, sample peak) and a mono
   8 kHz PCM stream that PHP reduces to 500 waveform values (0-100). A failed analysis does not stop the upload;
   `GET /audio/{id}/analysis` and `tools/analyze_audio.php` fill it in later.
5. `Converter::fingerprint()` runs `fpcalc -raw` over the first 120 seconds and stores the 32 bit values as
   base64. If `fpcalc` is missing it stores `NULL` and the analyzer computes it later.
6. The `audio` row is inserted. If that fails, the converted files are deleted.

Inserting or replacing a song's audio sends `pg_notify('beatstream_analyzer')` so the analyzer computes the
embedding (see [`RECOMMENDATIONS.md`](RECOMMENDATIONS.md)). `regenerateFormats()` recreates formats from FLAC Max
with a new base name, so files that are being streamed are never overwritten; the old ones are deleted after commit.

### Duplicate detection

With `checkDuplicates=true`, `POST /songs` calls `AudioController::findUploadDuplicates()` before converting:

- Candidates are songs whose length is within 5 % (at least 10 s) of the upload.
- `fingerprintSimilarity()` finds the best alignment of the two fingerprints by voting on matching values, then
  computes 1 - bit error rate. At least 30 values (about 4 s) must overlap. 0.8 or more counts as a duplicate.
- Candidates without a fingerprint get one on the fly, at most 20 per request.
- For matches, `Converter::qualityCheck()` reports the bits actually used and, above 48 kHz, the level above
  25 kHz, to spot upsampled "hi-res" files.

The response is 409 with the matches; the client can repeat the request without the check or with `replaceSongID`.

### Chunked uploads

`UploadController` handles files too large for one request (reverse proxy limits). Each upload is a directory
`uploads/<uploadID>/` with `meta.json` (owner, name, size, chunk size), a `data` file created at full size with
`ftruncate`, and an empty marker file per received chunk in `chunks/`. Chunks are written at their offset, in any
order and in parallel; a chunk only counts once its marker exists. `Api::file('audio')` accepts `audioUpload=<id>`
and returns the assembled file in `$_FILES` format; the upload is deleted when the request succeeds. Limits: 2 GiB
per file, 10 uploads per user, expiry 24 h after the last chunk, chunk size `BEATSTREAM_UPLOAD_CHUNK_SIZE` (1-512 MiB).

### Delivery

Media is only delivered by `GET /api/v1/images/{id}` and `/audio/{id}` (plus `/download`), which require access.
`Api::sendFile()` supports single `Range: bytes=` requests (206/416), `HEAD`, and `Content-Disposition` with a UTF-8
file name for downloads. It closes the session, disables the time limit and output buffering, and streams 64 KiB
blocks until the client disconnects. Responses are `Cache-Control: private, max-age=31536000, immutable`; an audio
fallback format (e.g. Opus Medium when Opus High is missing, see `AudioFormat::fallbacks()`) is sent with `no-cache`
and named in `X-Audio-Format`.

## Scrobbling internals

`IntegrationController` manages the `user_integration` rows (one per user and service) and the `scrobble_queue`.

- **Tokens** are encrypted with libsodium `secretbox`. The key is `sodium_crypto_generichash` of
  `BEATSTREAM_SECRET_KEY` (at least 32 characters). Stored format: `v1:` + base64(nonce + ciphertext). Without a
  valid key, scrobbling is unavailable. If the key changes, decryption fails and the integration gets a "please
  reconnect" error.
- **ListenBrainz** (`ListenBrainz.php`): the token is validated with `GET /1/validate-token`. Custom servers must be
  in `BEATSTREAM_LISTENBRAINZ_HOSTS` (checked when connecting and on every use, since the server sends requests to
  them). Up to 100 listens per `submit-listens` request.
- **Last.fm** (`LastFm.php`): web auth flow. `lastfm_authorize.php` stores a random state in the session and returns
  the Last.fm URL; `PUT /integrations/lastfm` checks the state (single use, 15 minutes) and exchanges the token for a
  session key with `auth.getSession`. Requests are signed (MD5 of sorted parameters + shared secret). Up to 50
  scrobbles per request; tracks under 30 s are skipped. Not available through API keys.
- **HttpClient** uses PHP stream wrappers (no curl), never follows redirects, times out after 10 s and reads at most
  1 MB. Failures throw `ScrobbleException` with `permanent` (do not retry) and `authFailed` (token rejected).
- **Flow:** `POST /songs/{id}/listen` sends "now playing"; `POST /songs/{id}/play` records the play, and
  `PlayController::completeListen()` calls `enqueue()` in the same transaction, one queue row per enabled service.
  Both endpoints run the network work in `afterResponse()`: a shutdown function that calls `fastcgi_finish_request()`
  first, so the player never waits.
- **Queue:** `processQueue()` claims due rows with `UPDATE ... FOR UPDATE SKIP LOCKED` (pushing `nextAttemptAt` 5
  minutes ahead), submits them in batches and deletes them on success. A batch rejected as invalid is retried one
  play at a time. Temporary failures are retried after 1, 2, 4, ... minutes (at most 6 h); after 15 attempts or a
  permanent error the play is dropped and the error is stored in `lastError`. The queue is processed by every play of
  the same user and by `cleanupJob.php --apply`.

## Background jobs and CLI tools

Run PHP tools inside the container. In production, run them as `www-data` so created files keep the right owner:

```shell
docker compose exec php php cleanupJob.php                                          # development
docker compose -f compose.prod.yaml exec -u www-data beatstream php cleanupJob.php --apply
```

### cleanupJob.php

Dry run by default; `--apply` deletes (`--dry-run` is accepted too). Meant for cron. In order:

1. Songs and albums without a credited artist (deleted through the controllers, so links and media go too).
2. API keys that expired more than 30 days ago.
3. `image` rows no entity references and `audio` rows no song references, with their files.
4. Expired chunked uploads.
5. Orphaned media files (`cleanupMedia()` from `tools/cleanup_media.php`).
6. Listens that were started but never completed within 2 days.
7. With `--apply`: due scrobbles, in batches until nothing is due.

Exit code 2 if deleting a media file failed, otherwise 0.

### Tools

| Command                                                                 | What                                                                                                                                                                                                       |
|-------------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `php tools/analyze_audio.php [--all]`                                   | Loudness and waveform for audio without analysis (`--all`: every audio again)                                                                                                                              |
| `php tools/cleanup_media.php [--delete] [--force]`                      | Warns about referenced files missing on disk, lists (or deletes) files no row references. Refuses to empty a directory the DB references nothing in, unless `--force`. Exit 2 on missing files or failures |
| `tools/backup.sh [--no-media] [--keep N]`                               | Host script for the dev stack: `pg_dump` (custom format, verified) and `tar` of `images/` and `audio/` into `backups/<date>_<time>/`. Restore commands are in the script header                            |
| `php database/migrate.php [--status] [--wait=S] [--no-create-database]` | Creates the database if missing and applies pending migrations. `--status` exits 2 if migrations are pending                                                                                               |
| `node tools/bulk_import.mjs ...`                                        | Imports album folders through the API, see below                                                                                                                                                           |

Migrations run in a transaction each and are recorded in `schema_migrations` with a checksum; a PostgreSQL advisory
lock keeps two instances from migrating at once. Both entrypoints run `migrate.php` before PHP-FPM starts
(`BEATSTREAM_AUTO_MIGRATE=0` turns it off). How to write one:
[`database/migrations/README.md`](../database/migrations/README.md).

### bulk_import.mjs

Needs Node.js and `cd tools && npm install` (`music-metadata`). It expects one folder per album below `--root`, each
with `00 - cover.png` and lossless audio files, optionally `description.txt` and `<track>.lrc` / `<track>.txt`
lyrics. Tags provide title, artists, album artists, genre, date, track/disc number, ISRC, label and catalog number.

```shell
node tools/bulk_import.mjs --root "/music/ToImport" --api http://localhost:8080/api/v1 --api-key <key> --dry-run
```

| Option               | Meaning                                                                         |
|----------------------|---------------------------------------------------------------------------------|
| `--root <path>`      | Folder with the album folders (required)                                        |
| `--api <url>`        | API base URL, default `$BEATSTREAM_API` or `http://localhost/api/v1`            |
| `--api-key <key>`    | Key of an admin, created with `adminAccess=true`, default `$BEATSTREAM_API_KEY` |
| `--dry-run`          | Only print what would be imported                                               |
| `--no-skip-existing` | Import albums that already exist (same title, primary artist and date)          |
| `--create-labels`    | Create missing labels instead of aborting                                       |
| `--limit <n>`        | Process at most n album folders                                                 |

Artists are never created: if any are missing, the importer lists them (with look-alike Unicode hints) and exits
with code 2. Songs are uploaded first, then the album; if the album fails, its new songs are deleted again.

## Configuration reference

Every environment variable BeatStream reads. "compose" means the variable is only substituted into the compose
files from `.env`; the others are read by the code or scripts named.

| Variable                               | Default                                             | Where used / meaning                                                                   |
|----------------------------------------|-----------------------------------------------------|----------------------------------------------------------------------------------------|
| `DB_HOST`                              | `localhost` (PHP), `postgres` (compose, analyzer)   | Database host. `dbConnection.php`, `docker/analyzer/common.py`                         |
| `DB_PORT`                              | `5432`                                              | Database port                                                                          |
| `DB_NAME`                              | `beatstream`                                        | Database name, also `POSTGRES_DB` of the postgres container                            |
| `DB_USER`                              | `beatstream`                                        | Database user, also `POSTGRES_USER`                                                    |
| `DB_PASSWORD`                          | empty (dev compose: `beatstream`)                   | Database password. Required by `compose.prod.yaml`                                     |
| `BEATSTREAM_DATA_DIR`                  | `<project>/data` (images: `/srv/beatstream/data`)   | Media and uploads. `globals.php`, entrypoints, analyzer                                |
| `BEATSTREAM_ALLOW_REGISTRATION`        | `1`                                                 | `0`/`false`/`no`/`off`: only admins create accounts. `globals.php`                     |
| `BEATSTREAM_SECRET_KEY`                | none (dev compose: fixed development key)           | Encrypts scrobbling tokens, at least 32 characters. `IntegrationController`            |
| `BEATSTREAM_LISTENBRAINZ_HOSTS`        | `api.listenbrainz.org`                              | Allowed ListenBrainz hosts (`host[:port]`, space/comma separated, `*` = any)           |
| `BEATSTREAM_LASTFM_API_KEY`            | none                                                | Last.fm API key, Last.fm is unavailable without it. `LastFm.php`                       |
| `BEATSTREAM_LASTFM_SHARED_SECRET`      | none                                                | Last.fm shared secret for request signatures                                           |
| `BEATSTREAM_UPLOAD_CHUNK_SIZE`         | `32`                                                | Chunk size in MiB (clamped to 1-512). `UploadController`                               |
| `BEATSTREAM_AUTO_MIGRATE`              | `1`                                                 | `0` skips `database/migrate.php` on container start. Entrypoints                       |
| `BEATSTREAM_DB_WAIT`                   | `60`                                                | Seconds the release image waits for the database (dev: fixed 60). `entrypoint.prod.sh` |
| `BEATSTREAM_RATE_LIMIT`                | `1`                                                 | `0` turns the nginx rate limits off. Release image only                                |
| `BEATSTREAM_RATE_LIMIT_RPS`            | `20`                                                | Requests per second per IP to PHP (pages and API)                                      |
| `BEATSTREAM_RATE_LIMIT_BURST`          | `500`                                               | Requests above that rate allowed at once                                               |
| `BEATSTREAM_RATE_LIMIT_AUTH`           | `10`                                                | Logins and sign ups per minute per IP                                                  |
| `BEATSTREAM_RATE_LIMIT_AUTH_BURST`     | `20`                                                | Logins and sign ups above that rate allowed at once                                    |
| `BEATSTREAM_TRUSTED_PROXIES`           | loopback and private ranges                         | Proxies whose client IP header is trusted, `none` = no proxy                           |
| `BEATSTREAM_REAL_IP_HEADER`            | `X-Forwarded-For`                                   | Header with the client IP (Cloudflare: `CF-Connecting-IP`)                             |
| `PHP_MEMORY_LIMIT`                     | `1G`                                                | `memory_limit`. `php.prod.ini`                                                         |
| `PHP_OPCACHE_MEMORY`                   | `128`                                               | `opcache.memory_consumption` in MB. `php.prod.ini`                                     |
| `PHP_OPCACHE_JIT`                      | `tracing`                                           | `opcache.jit`, `disable` turns the JIT off. `php.prod.ini`                             |
| `PHP_SESSION_LIFETIME`                 | `2592000`                                           | `session.gc_maxlifetime` in seconds. `php.prod.ini`                                    |
| `PHP_SESSION_COOKIE_SECURE`            | `0`                                                 | `1` behind HTTPS. `php.prod.ini`                                                       |
| `TZ`                                   | `UTC`                                               | `date.timezone`. `php.prod.ini`                                                        |
| `PHP_FPM_PM_MAX_CHILDREN`              | `20`                                                | PHP-FPM workers. `fpm-pool.prod.conf`                                                  |
| `PHP_FPM_PM_START_SERVERS`             | `4`                                                 | `fpm-pool.prod.conf`                                                                   |
| `PHP_FPM_PM_MIN_SPARE_SERVERS`         | `2`                                                 | `fpm-pool.prod.conf`                                                                   |
| `PHP_FPM_PM_MAX_SPARE_SERVERS`         | `8`                                                 | `fpm-pool.prod.conf`                                                                   |
| `PHP_FPM_PM_MAX_REQUESTS`              | `1000`                                              | Requests before a worker is recycled. `fpm-pool.prod.conf`                             |
| `XDEBUG_MODE`                          | `off`                                               | Xdebug mode of the dev `php` container                                                 |
| `PHP_IDE_CONFIG`                       | `serverName=beatstream`                             | Set by `compose.yaml` for PhpStorm path mappings                                       |
| `ANALYZER_THREADS`                     | `4`                                                 | Threads of the embedding model. `analyze.py`                                           |
| `ANALYZER_CPUS`                        | `4`                                                 | compose: CPU limit of the analyzer container                                           |
| `ANALYZER_POLL_SECONDS`                | `3600` (minimum 10)                                 | Fallback database check of `watcher.py`                                                |
| `ANALYZER_LOG_LEVEL`                   | `INFO`                                              | Python log level. `common.py`                                                          |
| `ANALYZER_MODEL_DIR`                   | `models/` next to the script (image: `/app/models`) | Location of the ONNX model. `analyze.py`                                               |
| `HTTP_PORT`                            | `8080` (`compose.yaml`), `80` (`compose.prod.yaml`) | compose: published HTTP port                                                           |
| `DB_HOST_PORT`                         | `5432`                                              | compose (dev): host port of PostgreSQL, bound to 127.0.0.1                             |
| `POSTGRES_VERSION`                     | `19`                                                | compose: tag of `pgvector/pgvector:pg<version>`                                        |
| `POSTGRES_DATA`                        | `./data/postgres`                                   | compose: database files, `pgdata` for the external Docker volume                       |
| `PHP_VERSION`                          | `8.6`                                               | compose / `Dockerfile` / `docker-bake.hcl`: PHP base image                             |
| `UID`, `GID`                           | `1000`                                              | compose (dev build): IDs given to `www-data`, so bind-mounted files stay editable      |
| `BEATSTREAM_NAMESPACE`                 | `r4zxrn3t`                                          | compose (prod): Docker Hub namespace of the images                                     |
| `BEATSTREAM_VERSION`                   | `latest`                                            | compose (prod): image tag                                                              |
| `NAMESPACE`, `VERSION`, `PLATFORMS`    | `r4zxrn3t`, `dev`, `linux/amd64,linux/arm64`        | `docker-bake.hcl`: image namespace, tag (`dev` is not tagged `latest`), platforms      |
| `BEATSTREAM_API`, `BEATSTREAM_API_KEY` | `http://localhost/api/v1`, none                     | Defaults for `--api` / `--api-key` of `tools/bulk_import.mjs`                          |

## Development notes

### Conventions

- `.editorconfig`: tabs (width 4), LF, UTF-8, final newline, no trailing whitespace. Wrap at about 120 characters.
- The code uses PHP 8.5 features (pipe operator `|>`, `array_any()`, typed class constants), so it needs PHP 8.5 or
  newer. The Docker images use PHP 8.6.
- Controllers are static classes; class constants are typed (`const string TABLE`).
- IDs are 7 lowercase alphanumeric characters, generated with `Database::generateID()`.
- SQL identifiers are unquoted camelCase; new camelCase columns go into `Database::COLUMN_NAMES`.
- Work that touches files after a database change goes through `Database::afterCommit()`. Endpoints that store an
  uploaded file before saving a row delete it again in a `finally` block if saving failed.
- Inline JavaScript in `.php` files must not contain `<?`, PHP would treat it as an open tag.

### PHP runs in Docker

There is no PHP on the host. Use the `php` container of the dev stack (see [`INSTALL.md`](INSTALL.md)):

```shell
docker compose up -d
docker compose exec php php -l controller/SongController.php      # lint
docker compose exec php php database/migrate.php --status
docker compose logs -f php                                        # PHP errors
```

Code changes are visible on the next request (no OPcache in development). Changes to `docker/php/*.ini` or
`*.conf` need `docker compose restart php`, changes to environment variables `docker compose up -d php`.

### Adding an API endpoint

1. Add the route to `api/v1/routes.php`, e.g. `$router->get('/songs/{id}/credits', 'songs/credits.php');`. Literal
   paths like `/songs/random` must be registered before `{id}` routes that could match them.
2. Create `api/v1/endpoints/songs/credits.php`. Start with an auth check, read input with the `Api` helpers, call a
   controller and finish with `Api::json()` or `Api::success()`. Errors are `Api::error($message, $status)`.
   For multipart `PATCH`/`PUT`, call `Api::parseMultipartBody()` first.
3. Put SQL and logic in a controller method. A new controller file also needs a case in `ControllerType` in
   `globals.php`, then the API autoloader finds it.
4. Document the endpoint in [`DOCUMENTATION.md`](DOCUMENTATION.md).

### Adding a migration

Add `database/migrations/<next version>_<name>.sql` (or `.php`) and run `docker compose restart php`. Never edit a
released migration. Details: [`database/migrations/README.md`](../database/migrations/README.md).

### Testing the API with curl

The dev stack listens on `http://localhost:8080` (or `HTTP_PORT` from `.env`). Log in with a session cookie, or
create an API key and send it as a header:

```shell
curl -c cookies.txt -X POST http://localhost:8080/api/v1/auth/login -d email=me@example.com -d password=secret
curl -b cookies.txt http://localhost:8080/api/v1/auth/me
curl -b cookies.txt -X POST http://localhost:8080/api/v1/api-keys -d adminAccess=true
curl -H "X-API-Key: <key>" "http://localhost:8080/api/v1/songs?limit=5&sortBy=releaseDate&sortOrder=desc"
curl -H "X-API-Key: <key>" -F title=Test -F artistIDs=ab3xz9k -F genre=Rock -F releaseDate=2026-01-01 \
     -F audio=@song.flac http://localhost:8080/api/v1/songs
```

The user needs `hasAccess` (new sign ups don't have it, an admin grants it in *Admin -> Users*). From Git Bash,
prefix `docker` commands that take container paths with `MSYS_NO_PATHCONV=1`, otherwise `/tmp/...` arguments are
rewritten to Windows paths.
