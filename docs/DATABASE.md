# BeatStream database

The schema of the PostgreSQL database, as created by the migrations in `database/migrations/`
(`0001_initial_schema.sql` to `0004_recommendations.sql`). This file describes the result of applying all of them. If
it disagrees with the migrations, the migrations are right.

## Overview

- **PostgreSQL:** 17 or newer is recommended (`docs/INSTALL.md`), the Docker setup uses 19 (`POSTGRES_VERSION` in
  `compose.yaml`). On 17+ `database/Migrator.php` creates the database with the builtin locale provider (`C.UTF-8`, the
  same as `POSTGRES_INITDB_ARGS` in `compose.yaml`), on older servers with the server's default
  locale.
- **Extensions:** `citext` (case-insensitive `username` and `email`) and `vector`
  ([pgvector](https://github.com/pgvector/pgvector), for `audio_embedding` and `style_cluster`). The schema uses
  `HALFVEC`, which needs pgvector 0.7 or newer. The Docker images use `pgvector/pgvector:pg<version>` for this.
  Migration `0004` stops with an error if the server does not have pgvector.
- **Migrations:** `database/migrate.php` creates the database if it is missing and applies the pending migrations,
  the Docker images run it on every start. How it works and how to write a migration:
  [`database/migrations/README.md`](../database/migrations/README.md). Applied migrations are recorded in
  [`schema_migrations`](#schema_migrations).
- **Lowercase column names:** identifiers are deliberately not quoted, so PostgreSQL folds them to lower case (`songID`
  is stored as `songid`). Queries can still use the camelCase spelling. PDO returns the lowercase names,
  `Database::fetchAll()` (`controller/Database.php`) maps them back with `Database::COLUMN_NAMES`, so every new
  camelCase column or alias that appears in a result row must be added there. This document uses the camelCase
  spelling of the migrations.
- **`users`, not `user`:** `user` is a reserved word in PostgreSQL.
- **No `ON DELETE` on most foreign keys.** Only the tables of `0004_recommendations.sql` cascade. Everything else is
  deleted by the controllers in the right order inside a transaction (see [Deleting](#deleting)).
- **Timestamps** are `TIMESTAMP(0)` (no time zone, whole seconds). PHP writes them itself with `date('Y-m-d H:i:s')`,
  in PHP's time zone (`date.timezone`, `TZ` in the production image, default UTC). The `LOCALTIMESTAMP(0)` defaults
  use the database session's time zone; they are used by `audio_embedding.analyzedAt` (the analyzer),
  `schema_migrations.appliedAt` and the `api_key.expirationDate` default.
- **Durations** (`song.songLength`, `album.duration`, `playlist.duration`) are integer milliseconds.

## IDs

Most tables have a random primary key of 7 characters from `[0-9a-z]` (`VARCHAR(7)`), e.g. `ab3xz9k`.
`Database::generateID($table, $column)` draws one with `random_int()` and repeats until no row has it. Every such
column has a `CHECK (... ~ '^[0-9a-z]{7}$')`, because PostgreSQL compares case-sensitively and user input is
lowercased with `Database::normalizeID()` before it is compared.

| Table                                       | Primary key                                                      |
|---------------------------------------------|------------------------------------------------------------------|
| `image`, `audio`, `lyrics`, `description`   | Random 7-character ID                                            |
| `users`, `label`, `song`, `album`, `artist` | Random 7-character ID                                            |
| `playlist`, `listen`                        | Random 7-character ID                                            |
| `plays`, `skips`                            | `BIGINT GENERATED ALWAYS AS IDENTITY` (never addressed by users) |
| `api_key`                                   | The key itself, 64 hex characters (`randomHex(32)`)              |
| `style_cluster`                             | Cluster number of the analyzer's k-means run, see below          |
| `schema_migrations`                         | Version number from the migration's file name                    |
| Join and per-user tables                    | Composite keys, see each table                                   |

`not_interested` has no primary key, only two partial unique indexes.

## Entity relationships

Catalog and media. `image` (referenced by `song`, `album`, `artist`, `label`, `playlist` and `users`) and
`description` (referenced by `album`, `artist` and `label`) are left out to keep the diagram readable.

```mermaid
erDiagram
    artist ||--o{ releases_song : credited
    song ||--o{ releases_song : "credits"
    artist ||--o{ releases_album : credited
    album ||--o{ releases_album : "credits"
    album ||--o{ in_album : "tracks"
    song ||--o{ in_album : "on"
    label |o--o{ album : publishes
    song |o--o| audio : audioID
    song |o--o| lyrics : lyricsID
    audio ||--o| audio_embedding : "analyzed as"
    style_cluster |o..o{ audio_embedding : "clusterID (no FK)"
    users |o--o| artist : "artist.userID"
    users |o--o{ playlist : creatorID
    playlist ||--o{ in_playlist : contains
    song ||--o{ in_playlist : "in"
```

Users and listening activity:

```mermaid
erDiagram
    users |o--o{ api_key : owns
    users |o--o{ plays : "userID (NULL = anonymous)"
    song ||--o{ plays : played
    album |o--o{ plays : "played from"
    users ||--o{ listen : "open listen"
    song ||--o{ listen : ""
    album |o--o{ listen : ""
    users ||--o{ skips : ""
    song ||--o{ skips : ""
    users ||--o{ not_interested : ""
    song |o--o{ not_interested : ""
    artist |o--o{ not_interested : ""
    users ||--o{ user_taste : ""
    song ||--o{ user_taste : ""
    users ||--o{ user_integration : connects
    users ||--o{ scrobble_queue : ""
    plays ||--o{ scrobble_queue : "queued for"
```

## Catalog

### song

A track. Credits, albums and playlists are in the join tables, the play count is counted from `plays`.

| Column        | Type         | Null | Default / constraint | Meaning                                                   |
|---------------|--------------|------|----------------------|-----------------------------------------------------------|
| `songID`      | VARCHAR(7)   | no   | PK, ID check         |                                                           |
| `title`       | VARCHAR(255) | no   |                      |                                                           |
| `genre`       | VARCHAR(255) | yes  |                      | Free text                                                 |
| `releaseDate` | DATE         | yes  |                      |                                                           |
| `songLength`  | INT          | yes  |                      | Milliseconds, set from the duration of the uploaded audio |
| `audioID`     | VARCHAR(7)   | yes  | FK `audio`           | The song's audio files, one audio row per song            |
| `imageID`     | VARCHAR(7)   | yes  | FK `image`           | Cover                                                     |
| `ISRC`        | VARCHAR(255) | yes  |                      | Searched case-insensitively, exact match                  |
| `lyricsID`    | VARCHAR(7)   | yes  | FK `lyrics`          | Owned by the song, deleted with it                        |

Indexes: `song_audioid_idx (audioID)`, `song_imageid_idx (imageID)`. Foreign keys have no `ON DELETE` action.

`SongController::deleteSong()` deletes the plays, open listens and queued scrobbles of the song
(`PlayController::deleteSongPlays()`), its `in_playlist`, `in_album` and `releases_song` rows, the song, its lyrics,
its audio (if no other song uses it) and its image (if unused), and recalculates the affected albums and playlists.
`skips`, `not_interested` and `user_taste` rows go by `ON DELETE CASCADE`. `cleanupJob.php --apply` deletes songs
without any `releases_song` row.

### album

| Column          | Type         | Null | Default / constraint | Meaning                                                                 |
|-----------------|--------------|------|----------------------|-------------------------------------------------------------------------|
| `albumID`       | VARCHAR(7)   | no   | PK, ID check         |                                                                         |
| `title`         | VARCHAR(255) | yes  |                      |                                                                         |
| `length`        | INT          | yes  |                      | Number of songs, recalculated by `AlbumController::recalculate()`       |
| `duration`      | INT          | yes  |                      | Sum of the songs' `songLength` in ms, recalculated the same way         |
| `releaseDate`   | DATE         | yes  |                      | Also moves the credited artists' `activeSince` earlier                  |
| `descriptionID` | VARCHAR(7)   | yes  | FK `description`     | Owned by the album                                                      |
| `isSingle`      | BOOLEAN      | no   | `FALSE`              | Singles are left out of `/albums/random` and the home page's album list |
| `labelID`       | VARCHAR(7)   | yes  | FK `label`           | Cleared when the label is deleted                                       |
| `catalogNumber` | VARCHAR(255) | yes  |                      |                                                                         |
| `imageID`       | VARCHAR(7)   | yes  | FK `image`           | Cover                                                                   |

Index: `album_labelid_idx (labelID)`.

`length` and `duration` are stored copies; every change to the track list or a song's length must call
`AlbumController::recalculate()`. The play count is `COUNT(*)` of `plays` with this `albumID`.

`AlbumController::deleteAlbum()` sets `albumID` to NULL in `plays` and `listen` (the plays keep counting for their
songs), deletes `in_album` and `releases_album`, the album, its description and its image (if unused). The songs are
kept. When the track list changes, plays and listens of songs that are no longer on the album lose the album
(`PlayController::detachRemovedAlbumSongs()`).

### artist

| Column          | Type         | Null | Default / constraint | Meaning                                                                   |
|-----------------|--------------|------|----------------------|---------------------------------------------------------------------------|
| `artistID`      | VARCHAR(7)   | no   | PK, ID check         |                                                                           |
| `name`          | VARCHAR(255) | no   |                      |                                                                           |
| `activeSince`   | DATE         | yes  |                      | Set by hand, moved earlier by album release dates (`updateActiveSince()`) |
| `descriptionID` | VARCHAR(7)   | yes  | FK `description`     | Owned by the artist                                                       |
| `imageID`       | VARCHAR(7)   | yes  | FK `image`           |                                                                           |
| `userID`        | VARCHAR(7)   | yes  | FK `users`           | User account that is this artist                                          |

Index: `artist_userid_idx (userID)` (not unique).

A user can be linked to at most one artist. This is checked by `ArtistController::insertArtist()` and
`updateArtist()`, not by the schema. Linking sets `users.isArtist` to TRUE, unlinking or deleting the artist sets it
to FALSE.

`ArtistController::deleteArtist()` deletes the albums and songs on which the artist is the only credited artist, the
artist's remaining credits, the artist, its description and its image (if unused). `not_interested` rows of the artist
go by `ON DELETE CASCADE`.

### label

| Column          | Type         | Null | Default / constraint | Meaning            |
|-----------------|--------------|------|----------------------|--------------------|
| `labelID`       | VARCHAR(7)   | no   | PK, ID check         |                    |
| `name`          | VARCHAR(255) | yes  |                      |                    |
| `descriptionID` | VARCHAR(7)   | yes  | FK `description`     | Owned by the label |
| `imageID`       | VARCHAR(7)   | yes  | FK `image`           |                    |

`LabelController::deleteLabel()` sets `album.labelID` to NULL first, then deletes the label, its description and its
image (if unused).

### releases_song, releases_album

Artist credits of songs and albums. Both tables have the same shape:

| Column               | Type       | Null | Default / constraint  | Meaning               |
|----------------------|------------|------|-----------------------|-----------------------|
| `artistID`           | VARCHAR(7) | no   | PK, FK `artist`       |                       |
| `songID` / `albumID` | VARCHAR(7) | no   | PK, FK `song`/`album` |                       |
| `artistIndex`        | INT        | yes  |                       | Credit order, 0-based |

Primary keys `(artistID, songID)` and `(artistID, albumID)`, indexes `releases_song_songid_idx (songID)` and
`releases_album_albumid_idx (albumID)`. Credits are replaced as a whole on update (delete, then insert in the given
order, duplicates skipped). Sorting by `artistName` uses the artist with `artistIndex = 0`.

### in_album

Track lists. A song can be on several albums.

| Column      | Type       | Null | Default / constraint | Meaning              |
|-------------|------------|------|----------------------|----------------------|
| `songID`    | VARCHAR(7) | no   | PK, FK `song`        |                      |
| `albumID`   | VARCHAR(7) | no   | PK, FK `album`       |                      |
| `songIndex` | INT        | yes  |                      | Track order, 0-based |

Primary key `(songID, albumID)`, index `in_album_albumid_idx (albumID)`. A song's "earliest album" (used for plays
without an album) is the one with the earliest `releaseDate`, albums without a date last, then by `albumID`
(`AlbumController::getSongAlbumID()`).

## Users and authentication

### users

| Column                   | Type         | Null | Default / constraint | Meaning                                                                 |
|--------------------------|--------------|------|----------------------|-------------------------------------------------------------------------|
| `userID`                 | VARCHAR(7)   | no   | PK, ID check         |                                                                         |
| `username`               | CITEXT       | no   | UNIQUE               | Case-insensitive                                                        |
| `email`                  | CITEXT       | no   | UNIQUE               | Case-insensitive                                                        |
| `userPassword`           | VARCHAR(255) | no   |                      | `password_hash()` result, Argon2id (bcrypt if PHP lacks Argon2)         |
| `hasAccess`              | BOOLEAN      | no   | `FALSE`              | Without it the user can't use the API (new sign-ups wait for an admin)  |
| `isAdmin`                | BOOLEAN      | no   | `FALSE`              |                                                                         |
| `isArtist`               | BOOLEAN      | no   | `FALSE`              | Kept in sync by `ArtistController` when an artist is linked to the user |
| `imageID`                | VARCHAR(7)   | yes  | FK `image`           | Profile picture                                                         |
| `recommendationsEnabled` | BOOLEAN      | no   | `TRUE`               | FALSE: random home page, default order instead of `forYou`, no autoplay |
| `historyPaused`          | BOOLEAN      | no   | `FALSE`              | TRUE: plays are stored without the user, skips are not stored           |
| `tasteUpdatedAt`         | TIMESTAMP(0) | yes  |                      | When `user_taste` was computed, NULL = compute again                    |

`UserController::insertUser()` creates the user and their Liked Music playlist in one transaction.
`tasteUpdatedAt` is reset to NULL by every change to the history or "not interested" list
(`HistoryController::tasteChanged()`) and for all users after the analyzer analyzed new songs.

`UserController::deleteUser()` deletes the user's playlists (including Liked Music), their artist profile (with
`ArtistController::deleteArtist()`), their open listens, scrobbling services and queue, API keys, the user and their
image (if unused). Their plays are kept with `userID = NULL`. `skips`, `not_interested` and `user_taste` go by
`ON DELETE CASCADE`.

Sessions are PHP sessions and are not stored in the database. Chunked uploads are kept in the data directory.

### api_key

| Column           | Type         | Null | Default / constraint          | Meaning                                               |
|------------------|--------------|------|-------------------------------|-------------------------------------------------------|
| `apiKey`         | VARCHAR(255) | no   | PK                            | The key, 64 hex characters, stored as is (not hashed) |
| `userID`         | VARCHAR(7)   | yes  | FK `users`                    | Owner                                                 |
| `canExpire`      | BOOLEAN      | yes  | `FALSE`                       |                                                       |
| `expirationDate` | TIMESTAMP(0) | yes  | `LOCALTIMESTAMP(0) + 30 days` | PHP inserts NULL when `canExpire` is FALSE            |
| `adminAccess`    | BOOLEAN      | yes  | `FALSE`                       | Only effective while the owner is still an admin      |

Index: `api_key_userid_idx (userID)`.

A key with `canExpire` is valid until `expirationDate`. `cleanupJob.php --apply` deletes keys that expired more than
30 days ago. Keys are deleted with their user.

## Playlists

### playlist

| Column       | Type         | Null | Default / constraint | Meaning                                                              |
|--------------|--------------|------|----------------------|----------------------------------------------------------------------|
| `playlistID` | VARCHAR(7)   | no   | PK, ID check         |                                                                      |
| `name`       | VARCHAR(255) | yes  |                      | `Liked Music` for the likes playlist                                 |
| `length`     | INT          | yes  |                      | Number of songs, recalculated by `PlaylistController::recalculate()` |
| `duration`   | INT          | yes  |                      | Sum of the songs' `songLength` in ms, recalculated the same way      |
| `isPublic`   | BOOLEAN      | no   | `FALSE`              | Public: visible to everyone; private: creator and admins only        |
| `kind`       | VARCHAR(16)  | no   | `'normal'`, check    | `normal` or `likes`                                                  |
| `imageID`    | VARCHAR(7)   | yes  | FK `image`           |                                                                      |
| `creatorID`  | VARCHAR(7)   | yes  | FK `users`           | Required for `likes`                                                 |

Constraints:

- `playlist_kind_check`: `kind IN ('normal', 'likes')`.
- `playlist_likes_creator_check`: a `likes` playlist has a `creatorID`.
- `playlist_likes_creatorid_idx`: unique partial index on `(creatorID) WHERE kind = 'likes'`, so a user has at most
  one Liked Music.
- Index `playlist_creatorid_idx (creatorID)`.

**Liked Music** (`kind = 'likes'`) is created private together with the user. `PlaylistController::getLikesPlaylistID()`
creates it if it is missing. Its name and image can't be changed, and it can only be deleted together with its user.
The API also reaches it as `/playlists/LM`. Its songs are listed by `addDate`, newest first. For the recommendations a
liked song weighs three times as much as a song in another playlist of the user.

`PlaylistController::deletePlaylist()` deletes the `in_playlist` rows, the playlist and its image (if unused).

### in_playlist

| Column       | Type         | Null | Default / constraint | Meaning                                            |
|--------------|--------------|------|----------------------|----------------------------------------------------|
| `songID`     | VARCHAR(7)   | no   | PK, FK `song`        |                                                    |
| `playlistID` | VARCHAR(7)   | no   | PK, FK `playlist`    |                                                    |
| `songIndex`  | INT          | yes  |                      | Playlist order, 0-based; added songs get `MAX + 1` |
| `addDate`    | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | When the song was added (always set by PHP)        |

Primary key `(songID, playlistID)`, so a song is at most once in a playlist. Index `in_playlist_playlistid_idx
(playlistID)`. Replacing a playlist's songs keeps the `addDate` of the songs that stay. Removing a song leaves a gap in
`songIndex`.

## Media

File names in `image` and `audio` are names only. The directories are listed in
[Storage layout](DOCUMENTATION.md#storage-layout). Media rows can be shared by several owners and are deleted when the
last reference is gone (`ImageController::deleteIfUnused()`, `AudioController::deleteAudio()`), the files after the
transaction commits (`Database::afterCommit()`). `cleanupJob.php` deletes rows that nothing references anymore.

### image

| Column              | Type         | Null | Default / constraint | Meaning                                                          |
|---------------------|--------------|------|----------------------|------------------------------------------------------------------|
| `imageID`           | VARCHAR(7)   | no   | PK, ID check         |                                                                  |
| `pHash`             | VARCHAR(255) | no   |                      | 64-bit difference hash as 16 hex characters (`differenceHash()`) |
| `sha256Hash`        | VARCHAR(255) | no   |                      | SHA-256 of the uploaded file                                     |
| `largeName`         | VARCHAR(255) | yes  |                      | WebP, at most 640 px                                             |
| `thumbnailName`     | VARCHAR(255) | yes  |                      | WebP, at most 80 px                                              |
| `originalImageName` | VARCHAR(255) | yes  |                      | Lossless PNG up to 9000 px, only for song and album covers       |
| `jpegImageName`     | VARCHAR(255) | yes  |                      | JPEG, at most 640 px                                             |

Index: `image_sha256hash_idx (sha256Hash)` (not unique). `ImageController::insertImage()` returns the existing row
for a byte-identical upload instead of storing it again; if the existing row has no original but the new upload needs
one, the row is updated with new files.

Referenced by `song`, `album`, `users`, `playlist`, `artist` and `label` (`ImageController::REFERENCING_TABLES`).

### audio

| Column               | Type         | Null | Default / constraint | Meaning                                                            |
|----------------------|--------------|------|----------------------|--------------------------------------------------------------------|
| `audioID`            | VARCHAR(7)   | no   | PK, ID check         |                                                                    |
| `bitDepth`           | INT          | yes  |                      | Of the FLAC Max file                                               |
| `sampleRate`         | INT          | yes  |                      | Of the FLAC Max file, Hz                                           |
| `flacFilename`       | VARCHAR(255) | yes  |                      | FLAC Max (original resolution)                                     |
| `flacNormalFilename` | VARCHAR(255) | yes  |                      | FLAC Normal (16 bit / 44.1 kHz)                                    |
| `opusFilename`       | VARCHAR(255) | yes  |                      | Opus High                                                          |
| `opusMediumFilename` | VARCHAR(255) | yes  |                      | Opus Medium                                                        |
| `opusLowFilename`    | VARCHAR(255) | yes  |                      | Opus Low                                                           |
| `loudness`           | REAL         | yes  |                      | Integrated loudness in LUFS (EBU R128), NULL = not analyzed yet    |
| `samplePeak`         | REAL         | yes  |                      | Highest sample in dBFS                                             |
| `waveform`           | TEXT         | yes  |                      | JSON array of 500 integers 0..100 (`Converter::WAVEFORM_BINS`)     |
| `fingerprint`        | TEXT         | yes  |                      | Chromaprint of the first 120 s; NULL = not computed, `''` = failed |

The file columns map to `AudioFormat::column()` (`objects/Audio.php`). `loudness`, `samplePeak` and `waveform` are
measured on upload (`Converter::analyze()`), for older audio on the first `GET /audio/{id}/analysis` or by
`tools/analyze_audio.php`. `fingerprint` is the output of `fpcalc -raw`, the 32-bit values packed little-endian and
base64-encoded. It is computed by PHP on upload, by the analyzer for older audio, or on the fly by
`AudioController::findDuplicates()` (which compares it with songs of about the same `songLength`).

`AudioController::deleteAudio()` only deletes the row if no song references it. `audio_embedding` goes by
`ON DELETE CASCADE`.

### lyrics, description

Long texts in their own tables, so listing songs, albums etc. stays light (`controller/TextController.php`).

| Column                       | Type       | Null | Default / constraint | Meaning |
|------------------------------|------------|------|----------------------|---------|
| `lyricsID` / `descriptionID` | VARCHAR(7) | no   | PK, ID check         |         |
| `content`                    | TEXT       | no   |                      |         |

Lyrics belong to a `song`, descriptions to an `album`, `artist` or `label`. Every row has exactly one owner and is
deleted with it; this is done by the controllers, not by the schema. Blank text is not stored, the owner's column is
NULL instead.

## Listening

### plays

One row per completed listen. Song and album play counts are `COUNT(*)` over this table.

| Column       | Type         | Null | Default / constraint | Meaning                                                                    |
|--------------|--------------|------|----------------------|----------------------------------------------------------------------------|
| `playID`     | BIGINT       | no   | PK, identity         |                                                                            |
| `songID`     | VARCHAR(7)   | no   | FK `song`            |                                                                            |
| `albumID`    | VARCHAR(7)   | yes  | FK `album`           | Album the song was played from, or its earliest album; NULL if on no album |
| `userID`     | VARCHAR(7)   | yes  | FK `users`           | Who played it; NULL if the user was deleted or had `historyPaused`         |
| `playedDate` | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | When the play was recorded (completion of the listen, set by PHP)          |

Indexes: `plays_songid_idx (songID)`, `plays_albumid_idx (albumID)`, `plays_userid_playeddate_idx (userID, playedDate)`.

Plays are only created by `PlayController::completeListen()` from an open [`listen`](#listen): the listen row is
deleted and the play inserted in one transaction, and the play is queued for the user's scrobbling services. A play
with `userID = NULL` still counts for the song and the album, but is not in anyone's history and does not influence
recommendations.

A user's history is their plays. Deleting history (`HistoryController`) deletes the rows for good, so play counts go
down; their `scrobble_queue` rows are deleted first. Deleting a song deletes its plays, deleting an album or removing
a song from it sets `albumID` to NULL, deleting a user sets `userID` to NULL.

### listen

A listen the player started (`POST /songs/{id}/listen`) and that has not counted as a play yet.

| Column      | Type         | Null | Default / constraint | Meaning                                         |
|-------------|--------------|------|----------------------|-------------------------------------------------|
| `listenID`  | VARCHAR(7)   | no   | PK, ID check         | Returned to the player, sent back with the play |
| `userID`    | VARCHAR(7)   | no   | FK `users`           |                                                 |
| `songID`    | VARCHAR(7)   | no   | FK `song`            |                                                 |
| `albumID`   | VARCHAR(7)   | yes  | FK `album`           | Resolved like `plays.albumID`                   |
| `startedAt` | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | Set by PHP                                      |

Indexes: `listen_userid_idx (userID)`, `listen_songid_idx (songID)`, `listen_albumid_idx (albumID)`.

A user has at most one open listen: `PlayController::startListen()` deletes the previous one before inserting. This is
enforced in code only, `listen_userid_idx` is not unique. `completeListen()` accepts the listen once half of the
song's length (at most 240 s, 3 s tolerance) has passed since `startedAt`. Listens older than two days are deleted by
`cleanupJob.php`.

### skips

A song the user moved on from before it counted as a play, a weak "not now" for the recommendations.

| Column            | Type         | Null | Default / constraint | Meaning                                         |
|-------------------|--------------|------|----------------------|-------------------------------------------------|
| `skipID`          | BIGINT       | no   | PK, identity         |                                                 |
| `userID`          | VARCHAR(7)   | no   | FK `users`, cascade  |                                                 |
| `songID`          | VARCHAR(7)   | no   | FK `song`, cascade   |                                                 |
| `listenedSeconds` | INT          | no   |                      | Seconds between the listen's start and the skip |
| `skippedAt`       | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | Set by PHP                                      |

Indexes: `skips_userid_skippedat_idx (userID, skippedAt)`, `skips_songid_idx (songID)`.

Recorded by `PlayController::startListen()` when it replaces an open listen of another song that was open for less
than the time a play needs. Not recorded while the user's history is paused. Deleted by `DELETE /history/skips` and
by deleting a history range.

## Scrobbling

### user_integration

A connected ListenBrainz or Last.fm account (`controller/IntegrationController.php`).

| Column           | Type         | Null | Default / constraint | Meaning                                                                  |
|------------------|--------------|------|----------------------|--------------------------------------------------------------------------|
| `userID`         | VARCHAR(7)   | no   | PK, FK `users`       |                                                                          |
| `service`        | VARCHAR(16)  | no   | PK, check            | `listenbrainz` or `lastfm`                                               |
| `apiUrl`         | VARCHAR(255) | yes  |                      | ListenBrainz server, NULL = `api.listenbrainz.org`                       |
| `token`          | TEXT         | no   |                      | ListenBrainz user token or Last.fm session key, encrypted                |
| `remoteUsername` | VARCHAR(255) | yes  |                      | Username on the service                                                  |
| `isEnabled`      | BOOLEAN      | no   | `TRUE`               | Disabled: no scrobbles, the queued ones are deleted                      |
| `lastError`      | TEXT         | yes  |                      | Last submission error (at most 1000 characters), cleared after a success |
| `lastErrorAt`    | TIMESTAMP(0) | yes  |                      |                                                                          |
| `connectedAt`    | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | Set by PHP                                                               |

Constraint `user_integration_service_check`: `service IN ('listenbrainz', 'lastfm')`.

`token` is `v1:` followed by base64 of a nonce and the libsodium `crypto_secretbox` of the token, with a key derived
from `BEATSTREAM_SECRET_KEY` (`sodium_crypto_generichash`). Connecting again updates the row
(`ON CONFLICT ... DO UPDATE`). Disconnecting deletes the row and the user's queue for that service.

### scrobble_queue

Plays waiting to be submitted to a service.

| Column          | Type         | Null | Default / constraint | Meaning                                                                 |
|-----------------|--------------|------|----------------------|-------------------------------------------------------------------------|
| `playID`        | BIGINT       | no   | PK, FK `plays`       |                                                                         |
| `service`       | VARCHAR(16)  | no   | PK                   | Same values as `user_integration.service` (not checked here)            |
| `userID`        | VARCHAR(7)   | no   | FK `users`           | Whose integration submits it                                            |
| `listenedAt`    | TIMESTAMP(0) | no   |                      | When the listen started (`listen.startedAt`), sent as the scrobble time |
| `attempts`      | INT          | no   | `0`                  | Incremented each time the entry is claimed                              |
| `nextAttemptAt` | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | Not submitted before this time                                          |

Indexes: `scrobble_queue_userid_idx (userID, nextAttemptAt)`, `scrobble_queue_nextattemptat_idx (nextAttemptAt)`.

`userID` is needed because `plays.userID` is NULL while the user's history is paused, but the play is still scrobbled.
There is no foreign key to `user_integration`.

`IntegrationController::enqueue()` adds one row per enabled service in the transaction that records the play.
`processQueue()` (after each of the user's plays and from `cleanupJob.php --apply`) claims due rows with
`FOR UPDATE SKIP LOCKED`, increments `attempts` and pushes `nextAttemptAt` 5 minutes ahead, so parallel runs don't
submit them twice. Submitted rows are deleted. After a temporary error the next attempt is 1, 2, 4, ... minutes later
(at most 6 hours). After 15 attempts, a permanent error, or when the play, the song's artist or the integration is
gone, the row is deleted. `plays` rows can't be deleted while queue rows reference them, so every code path that
deletes plays deletes their queue rows first.

## Recommendations and analysis

Added by `0004_recommendations.sql`. All foreign keys of these tables use `ON DELETE CASCADE`. How the
recommendations use them: `controller/RecommendationController.php`, the analyzer: `docker/analyzer/README.md`.

### not_interested

"Not interested": the song, or every song of the artist, is never recommended to the user.

| Column     | Type         | Null | Default / constraint | Meaning         |
|------------|--------------|------|----------------------|-----------------|
| `userID`   | VARCHAR(7)   | no   | FK `users`, cascade  |                 |
| `songID`   | VARCHAR(7)   | yes  | FK `song`, cascade   | Either this ... |
| `artistID` | VARCHAR(7)   | yes  | FK `artist`, cascade | ... or this     |
| `addedAt`  | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  | Set by PHP      |

Constraint `not_interested_target_check`: exactly one of `songID` and `artistID` is set. Unique partial indexes
`not_interested_song_idx (userID, songID) WHERE songID IS NOT NULL` and
`not_interested_artist_idx (userID, artistID) WHERE artistID IS NOT NULL`; inserts use `ON CONFLICT DO NOTHING`.
No primary key.

Besides excluding them, a song marked "not interested" counts as a strong negative signal (weight -5) when the taste is
computed.

### user_taste

How well each song fits the user's taste, a cache computed by `RecommendationController::taste()`.

| Column   | Type       | Null | Default / constraint    | Meaning |
|----------|------------|------|-------------------------|---------|
| `userID` | VARCHAR(7) | no   | PK, FK `users`, cascade |         |
| `songID` | VARCHAR(7) | no   | PK, FK `song`, cascade  |         |
| `score`  | REAL       | no   |                         | 0..1    |

Primary key `(userID, songID)`.

The user's rows are replaced as a whole (delete, then insert) in a transaction that holds
`pg_advisory_xact_lock(hashtext('beatstream-taste:<userID>'))`, then `users.tasteUpdatedAt` is set. The taste is
computed again when `tasteUpdatedAt` is NULL, older than a day, or older than 10 minutes and the user has new plays,
skips or playlist additions since then. Songs without a row get a neutral score (0.25). Without any history the table
has no rows for the user.

### audio_embedding

The analyzer's result for one `audio` row, computed from the FLAC Max file (or the best existing format) with the
Discogs-EffNet model.

| Column       | Type          | Null | Default / constraint    | Meaning                                                             |
|--------------|---------------|------|-------------------------|---------------------------------------------------------------------|
| `audioID`    | VARCHAR(7)    | no   | PK, FK `audio`, cascade |                                                                     |
| `model`      | VARCHAR(64)   | no   |                         | Analyzer model, currently `discogs-effnet-bsdynamic-1`              |
| `embedding`  | HALFVEC(1280) | yes  |                         | Mean embedding over the song, length 1; NULL if the analysis failed |
| `styles`     | HALFVEC(400)  | yes  |                         | Mean probability of each Discogs style; NULL if the analysis failed |
| `clusterID`  | INT           | yes  |                         | `style_cluster` of the song (no foreign key)                        |
| `error`      | TEXT          | yes  |                         | Why the analysis failed (at most 1000 characters)                   |
| `analyzedAt` | TIMESTAMP(0)  | no   | `LOCALTIMESTAMP(0)`     | Set by the analyzer with `LOCALTIMESTAMP(0)`                        |

Index: `audio_embedding_clusterid_idx (clusterID)`. There is no vector index, similarity queries scan all rows
(`embedding <=> other`, the cosine distance).

Only audio that a song references is analyzed. An audio is pending if it has no row or a row with another `model`
(`PENDING_EMBEDDINGS_SQL` in `docker/analyzer/common.py`). Failed analyses (`error` set) are only retried with
`analyze.py --retry-failed`; `--all` sets every `model` to `reanalyze`. Rows are written with
`INSERT ... ON CONFLICT (audioID) DO UPDATE`. The analyzer is started by `NOTIFY beatstream_analyzer`, which PHP sends
after uploads (`AudioController::notifyAnalyzer()`).

### style_cluster

Groups of songs that sound alike (k-means over the embeddings), the style mixes of the home page (mix key
`style-<clusterID>-<hash>`, only clusters with at least 8 songs).

| Column      | Type          | Null | Default / constraint | Meaning                                                          |
|-------------|---------------|------|----------------------|------------------------------------------------------------------|
| `clusterID` | INT           | no   | PK                   | Number of the cluster in the last k-means run (0-based)          |
| `name`      | VARCHAR(255)  | no   |                      | The two most typical Discogs styles, e.g. `Deep House & Minimal` |
| `styles`    | TEXT          | no   |                      | JSON `[[style, probability], ...]`, the 5 most frequent styles   |
| `centroid`  | HALFVEC(1280) | no   |                      | Cluster center                                                   |
| `size`      | INT           | no   |                      | Number of songs                                                  |

Rebuilt completely by `analyze.py` (`recluster()`) after every run that analyzed songs, or when the table is empty: in
one transaction all rows are deleted and inserted again and `audio_embedding.clusterID` is reassigned. The IDs
therefore change. The number of clusters is `round(sqrt(songs / 4))`, between 1 and 24; the previous centroids are the
starting point if the number stays the same. Empty clusters are not stored, so IDs can have gaps.

## Migration bookkeeping

### schema_migrations

Created by `Migrator::createTable()` (`database/Migrator.php`), not by a migration.

| Column      | Type         | Null | Default / constraint | Meaning                                          |
|-------------|--------------|------|----------------------|--------------------------------------------------|
| `version`   | INT          | no   | PK                   | Number in front of the file name                 |
| `name`      | VARCHAR(255) | no   |                      | File name                                        |
| `checksum`  | CHAR(64)     | no   |                      | SHA-256 of the file with `\r\n` replaced by `\n` |
| `appliedAt` | TIMESTAMP(0) | no   | `LOCALTIMESTAMP(0)`  |                                                  |

`migrate.php` warns when an applied file's checksum changed or an applied version has no file. A database that has
the BeatStream tables but no `schema_migrations` table gets `0001` recorded without running it.

## Deleting

Because most foreign keys have no `ON DELETE` action, deleting a row that is still referenced fails. The controllers
delete or detach the references first, all in one transaction (`Database::transaction()`, nested calls join the outer
one):

| Deleted                                           | What happens to references                                                                                                                      |
|---------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------|
| User (`UserController::deleteUser()`)             | Playlists and artist profile deleted, plays anonymized, listens, integrations, queue and API keys deleted; skips, not interested, taste cascade |
| Artist (`ArtistController::deleteArtist()`)       | Albums and songs only they are credited on deleted, other credits removed, not interested cascades                                              |
| Album (`AlbumController::deleteAlbum()`)          | Plays and listens lose the album, track list and credits deleted, songs kept                                                                    |
| Song (`SongController::deleteSong()`)             | Plays, listens, queue, playlist and album entries, credits, lyrics, audio deleted; skips, not interested, taste cascade                         |
| Label (`LabelController::deleteLabel()`)          | Albums lose the label                                                                                                                           |
| Playlist (`PlaylistController::deletePlaylist()`) | Entries deleted; Liked Music only with its user                                                                                                 |
| Audio (`AudioController::deleteAudio()`)          | Only if no song uses it; embedding cascades                                                                                                     |
| Image (`ImageController::deleteIfUnused()`)       | Only if nothing references it                                                                                                                   |

Descriptions, lyrics and unused images are deleted together with their owner.

## Other database objects

- **Triggers and functions:** none. `0004` contains one anonymous `DO` block that checks `pg_available_extensions` for
  pgvector.
- **Enums:** none. Fixed value sets are `VARCHAR` columns with `CHECK` constraints (`playlist.kind`,
  `user_integration.service`).
- **Check constraints:** the ID format checks, `playlist_kind_check`, `playlist_likes_creator_check`,
  `user_integration_service_check`, `not_interested_target_check`.
- **Sequences:** only the identity columns `plays.playID` and `skips.skipID`.
- **Advisory locks:** `Migrator` key `4242017031` (one migration run at a time), `analyze.py` key `4242017032` (one
  analysis at a time), and the per-user taste lock above.
- **Notifications:** channel `beatstream_analyzer` (`pg_notify` from PHP, `LISTEN` in `docker/analyzer/watcher.py`).
