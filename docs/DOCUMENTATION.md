# BeatStream API v1

The API works on the schema in `random shit/tables2.sql` (database `beatstream2`) and uses the controllers in
`../controller` and the objects in `objects/`. The previous API, its controllers and objects are archived in
`legacy/` and are no longer loaded by anything.

## Conventions

- **Base URL:** `/api/v1`
- **Media is referenced by ID only.** Songs, albums, artists, playlists, users and labels contain an `imageID`,
  songs an `audioID`. Fetch the files through [`/images/{id}`](#images) and [`/audio/{id}`](#audio).
  File names are never exposed.
- **Dates** are `YYYY-MM-DD` strings, **durations** are integer milliseconds.
- **Input** can be sent as `multipart/form-data`, `application/x-www-form-urlencoded`, JSON
  (`Content-Type: application/json`) or query parameters (for GET). File uploads require multipart.
  PHP versions before 8.4 can't parse multipart bodies of `PATCH`/`PUT`/`DELETE` requests, so send those as `POST`
  with the header `X-HTTP-Method-Override: PATCH` (or `PUT`/`DELETE`). The override is accepted on every PHP version.
- **IDs** are random strings of 7 lowercase alphanumeric characters (e.g. `"ab3xz9k"`). They are case-insensitive,
  input in uppercase is accepted. Lists (`artistIDs`, `songIDs`) accept `ids[]=ab3xz9k&ids[]=qw7pl2m`, a JSON array
  or `"ab3xz9k,qw7pl2m"`.
  Booleans accept `true/false`, `1/0`, `yes/no`, `on/off`.
- **Responses:** reads return the object / array directly. Writes return
  `{"success": true, "message": "...", ...}` with the new IDs (e.g. `"songID"`).
  Errors always return `{"success": false, "error": "..."}`.

| Status | Meaning                                                   |
|--------|-----------------------------------------------------------|
| 400    | Missing or invalid parameter                              |
| 401    | Not logged in, or invalid/expired API key                 |
| 403    | No access, not an admin, or not the owner of the resource |
| 404    | Resource or endpoint not found                            |
| 405    | Route exists, but not for this HTTP method                |
| 409    | Conflict (duplicate username/email, song already added)   |

## Authentication

Every endpoint except `/auth/login`, `/auth/signup` and `/auth/logout` requires authentication, either

- a **session** created by `POST /auth/login`, or
- an **API key**, sent as `X-API-Key: <key>` header, `Authorization: Bearer <key>` header or `api_key` parameter.

Requests need a user with `hasAccess`. New accounts from `/auth/signup` have no access until an admin grants it.
An API key only has admin rights if it was created with `adminAccess` **and** its user still is an admin, and it
stops working when its user loses access.

Passwords are hashed with Argon2id (`password_hash`). There is no `salt` column anymore.

## Listing parameters

All list, search and `.../songs` / `.../albums` endpoints accept:

| Parameter   | Description                                                              |
|-------------|--------------------------------------------------------------------------|
| `sortBy`    | One of the sort keys listed per resource (case-insensitive)              |
| `sortOrder` | `asc` (default) or `desc`                                                |
| `limit`     | Maximum number of results                                                |
| `offset`    | Number of results to skip, requires `limit`                              |
| `query`     | Search endpoints only. Every word must match one of the searched fields. |

`/random` endpoints accept `limit` (max 100).

## Data models

### Song

Sort keys: `songID`, `title` (default), `artistName` (first credited artist), `genre`, `releaseDate`, `length`,
`playcount`, `isrc`. Search matches title, artist names, exact ISRC and exact ID.

| Field         | Type             | Description                                |
|---------------|------------------|--------------------------------------------|
| `songID`      | ID               |                                            |
| `title`       | string           |                                            |
| `artists`     | array of strings | Credited artist names, same order as below |
| `artistIDs`   | array of IDs     |                                            |
| `genre`       | string \| null   |                                            |
| `releaseDate` | date \| null     |                                            |
| `songLength`  | integer          | Milliseconds                               |
| `audioID`     | ID \| null       | See [Audio](#audio)                        |
| `imageID`     | ID \| null       | See [Images](#images)                      |
| `isrc`        | string \| null   |                                            |
| `lyricsID`    | ID \| null       | See [Lyrics](#lyrics-and-descriptions)     |
| `playcount`   | integer          | Incremented by `POST /songs/{id}/play`     |

### Album

Sort keys: `albumID`, `title` (default), `artistName`, `releaseDate`, `isSingle`, `length`, `duration`,
`labelName`, `catalogNumber`. Search matches title, artist names, song titles, label name, exact catalog number
and exact ID.

| Field           | Type             | Description                                  |
|-----------------|------------------|----------------------------------------------|
| `albumID`       | ID               |                                              |
| `title`         | string           |                                              |
| `songIDs`       | array of IDs     | Track order                                  |
| `artists`       | array of strings |                                              |
| `artistIDs`     | array of IDs     |                                              |
| `length`        | integer          | Number of songs (calculated)                 |
| `duration`      | integer          | Total milliseconds (calculated)              |
| `releaseDate`   | date \| null     |                                              |
| `descriptionID` | ID \| null       | See [Descriptions](#lyrics-and-descriptions) |
| `isSingle`      | boolean          |                                              |
| `labelID`       | ID \| null       |                                              |
| `labelName`     | string \| null   |                                              |
| `catalogNumber` | string \| null   |                                              |
| `imageID`       | ID \| null       |                                              |

### Artist

Sort keys: `artistID`, `name` (default), `activeSince`, `userID`. Search matches name and exact ID.

| Field           | Type         | Description                                      |
|-----------------|--------------|--------------------------------------------------|
| `artistID`      | ID           |                                                  |
| `name`          | string       |                                                  |
| `activeSince`   | date \| null | Moved back automatically to the earliest release |
| `descriptionID` | ID \| null   | See [Descriptions](#lyrics-and-descriptions)     |
| `imageID`       | ID \| null   |                                                  |
| `userID`        | ID \| null   | Linked user account                              |

### Playlist

Sort keys: `playlistID`, `name` (default), `length`, `duration`, `creatorID`, `creatorName`.
Search matches name, creator username and exact ID.

| Field         | Type           | Description                     |
|---------------|----------------|---------------------------------|
| `playlistID`  | ID             |                                 |
| `name`        | string         |                                 |
| `songIDs`     | array of IDs   | Playlist order                  |
| `length`      | integer        | Number of songs (calculated)    |
| `duration`    | integer        | Total milliseconds (calculated) |
| `imageID`     | ID \| null     |                                 |
| `creatorID`   | ID \| null     |                                 |
| `creatorName` | string \| null |                                 |

### User

Sort keys: `userID`, `username` (default), `email` (admins only), `hasAccess`, `isAdmin`, `isArtist`.
Search matches username and exact ID, for admins also email.

| Field       | Type       | Description                                          |
|-------------|------------|------------------------------------------------------|
| `userID`    | ID         |                                                      |
| `username`  | string     |                                                      |
| `hasAccess` | boolean    |                                                      |
| `isAdmin`   | boolean    |                                                      |
| `isArtist`  | boolean    | Set automatically when an artist profile is linked   |
| `imageID`   | ID \| null |                                                      |
| `email`     | string     | Only included for the user themselves and for admins |

The password hash is never returned.

### Label

Sort keys: `labelID`, `name` (default). Search matches name and exact ID.

| Field           | Type       | Description                                  |
|-----------------|------------|----------------------------------------------|
| `labelID`       | ID         |                                              |
| `name`          | string     |                                              |
| `descriptionID` | ID \| null | See [Descriptions](#lyrics-and-descriptions) |
| `imageID`       | ID \| null |                                              |

## Endpoints

"Access" = logged in with `hasAccess`. "Admin" = access and admin rights.

### Songs

| Method | Route                | Auth   | Description                                                                        |
|--------|----------------------|--------|------------------------------------------------------------------------------------|
| GET    | `/songs`             | Access | List songs                                                                         |
| GET    | `/songs/search`      | Access | Search songs                                                                       |
| GET    | `/songs/random`      | Access | Random songs (default 20)                                                          |
| GET    | `/songs/{id}`        | Access | Single song                                                                        |
| GET    | `/songs/{id}/album`  | Access | `{"album": Album, "index": n}`, the earliest album containing the song             |
| GET    | `/songs/{id}/albums` | Access | All albums containing the song, earliest release first                             |
| POST   | `/songs/{id}/play`   | Access | Increment the playcount                                                            |
| POST   | `/songs`             | Access | Create a song, see below                                                           |
| DELETE | `/songs/{id}`        | Admin  | Delete the song, its lyrics, audio and image (if unused). Updates albums/playlists |

`POST /songs` (multipart): `title`*, `artistIDs`*, `genre`*, `releaseDate`*, `audio`* (lossless file, converted to
FLAC and Opus), `image` (file) or `imageID` (reuse an existing image), `isrc`, `lyrics` (plain text or LRC, timestamps
are stored as sent).
Non-admins must be one of the credited artists. Returns `songID`, `audioID`, `imageID`.

### Albums

| Method | Route                | Auth   | Description                                                |
|--------|----------------------|--------|------------------------------------------------------------|
| GET    | `/albums`            | Access | List albums                                                |
| GET    | `/albums/search`     | Access | Search albums                                              |
| GET    | `/albums/random`     | Access | Random albums, singles excluded (default 3)                |
| GET    | `/albums/{id}`       | Access | Single album                                               |
| GET    | `/albums/{id}/songs` | Access | The album's songs in track order                           |
| POST   | `/albums`            | Access | Create an album, see below                                 |
| DELETE | `/albums/{id}`       | Admin  | Delete the album and its image (if unused), songs are kept |

`POST /albums`: `title`*, `artistIDs`*, `releaseDate`*, `songIDs`, `isSingle`, `description`, `labelID`,
`catalogNumber`, `image` (file) or `imageID`. Non-admins must be one of the credited artists.
`length` and `duration` are calculated from the songs. Returns `albumID`, `imageID`.

### Artists

| Method | Route                  | Auth   | Description                                                      |
|--------|------------------------|--------|------------------------------------------------------------------|
| GET    | `/artists`             | Access | List artists                                                     |
| GET    | `/artists/search`      | Access | Search artists                                                   |
| GET    | `/artists/random`      | Access | Random artists (default 3)                                       |
| GET    | `/artists/{id}`        | Access | Single artist                                                    |
| GET    | `/artists/{id}/songs`  | Access | Songs the artist is credited on (song sort keys)                 |
| GET    | `/artists/{id}/albums` | Access | Albums the artist is credited on (album sort keys, newest first) |
| POST   | `/artists`             | Access | Create an artist, see below                                      |
| DELETE | `/artists/{id}`        | Admin  | Delete the artist, see below                                     |

`POST /artists`: `name`*, `userID` (defaults to the caller, other users admin only), `description`,
`activeSince`, `image` (file) or `imageID`. A user can only have one artist profile.

Deleting an artist deletes the songs and albums on which they are the **only** credited artist. On collaborations
only their credit is removed.

### Playlists

| Method | Route                            | Auth            | Description                   |
|--------|----------------------------------|-----------------|-------------------------------|
| GET    | `/playlists`                     | Access          | List playlists                |
| GET    | `/playlists/search`              | Access          | Search playlists              |
| GET    | `/playlists/random`              | Access          | Random playlists (default 3)  |
| GET    | `/playlists/{id}`                | Access          | Single playlist               |
| GET    | `/playlists/{id}/songs`          | Access          | The playlist's songs in order |
| POST   | `/playlists`                     | Access          | Create, see below             |
| POST   | `/playlists/{id}/songs`          | Creator / Admin | Append song: `songID`*        |
| DELETE | `/playlists/{id}/songs/{songID}` | Creator / Admin | Remove a song                 |
| PATCH  | `/playlists/{id}`                | Creator / Admin | Edit, see below               |
| DELETE | `/playlists/{id}`                | Creator / Admin | Delete the playlist           |

`POST /playlists`: `name`*, `songIDs`, `creatorID` (defaults to the caller, other users admin only),
`image` (file) or `imageID`. Returns `playlistID`, `imageID`.

`PATCH /playlists/{id}` (multipart for image uploads, or JSON/form-encoded): all fields optional, omitted fields are
kept. `name`, `songIDs` (replaces all songs in the given order, send an empty value to clear), `image` (file) or
`imageID`, `removeImage` (boolean, back to the default image). The creator can't be changed. The previous image is
deleted if unused. Returns `playlistID`, `imageID`.

### Labels

| Method | Route                 | Auth   | Description                                         |
|--------|-----------------------|--------|-----------------------------------------------------|
| GET    | `/labels`             | Access | List labels                                         |
| GET    | `/labels/search`      | Access | Search labels                                       |
| GET    | `/labels/{id}`        | Access | Single label                                        |
| GET    | `/labels/{id}/albums` | Access | Albums released on the label (album sort keys)      |
| POST   | `/labels`             | Admin  | `name`*, `description`, `image` (file) or `imageID` |
| DELETE | `/labels/{id}`        | Admin  | Delete the label, its albums are kept without label |

### Users

| Method | Route                   | Auth   | Description                                                         |
|--------|-------------------------|--------|---------------------------------------------------------------------|
| GET    | `/users`                | Access | List users                                                          |
| GET    | `/users/search`         | Access | Search users                                                        |
| GET    | `/users/{id}`           | Access | Single user                                                         |
| GET    | `/users/{id}/playlists` | Access | Playlists created by the user (playlist sort keys)                  |
| POST   | `/users`                | Admin  | `username`*, `email`*, `password`*, `hasAccess`, `isAdmin`, `image` |
| PATCH  | `/users/{id}/access`    | Admin  | `access`* (boolean)                                                 |
| PATCH  | `/users/{id}/admin`     | Admin  | `admin`* (boolean)                                                  |
| DELETE | `/users/{id}`           | Admin  | Delete the user, their playlists, artist profile and API keys       |

### Authentication

| Method | Route          | Auth      | Description                                                                   |
|--------|----------------|-----------|-------------------------------------------------------------------------------|
| POST   | `/auth/login`  | –         | `email`*, `password`*. Starts a session, returns `{"success", "user"}`        |
| POST   | `/auth/logout` | –         | Ends the session                                                              |
| POST   | `/auth/signup` | –         | `username`*, `email`*, `password`*, `image` (file). Account has no access yet |
| GET    | `/auth/me`     | Logged in | The current user incl. `email`, `artistID` and `viaApiKey`                    |
| PATCH  | `/auth/me`     | Access    | Edit the own account, see below                                               |

`PATCH /auth/me` (multipart for image uploads, or JSON/form-encoded): all fields optional, omitted fields are kept.
`username`, `email`, `newPassword`, `image` (file), `removeImage` (boolean). Changing `email` or setting
`newPassword` requires `currentPassword` (403 if wrong). Access and admin flags can't be changed here. Returns
`{"success", "message", "user"}` with the updated user.

### API keys

| Method | Route       | Auth          | Description                                                                                                   |
|--------|-------------|---------------|---------------------------------------------------------------------------------------------------------------|
| GET    | `/api-keys` | Access        | The own keys: `[{"apiKey", "canExpire", "expirationDate", "adminAccess", "expired"}]`                         |
| POST   | `/api-keys` | Access        | `canExpire` (default `true`), `expiresAt` (default in 30 days), `adminAccess` (admins only). Returns `apiKey` |
| DELETE | `/api-keys` | Owner / Admin | `key`*, the key to delete (`api_key` is reserved for authenticating the request)                              |

### Images

| Method | Route                   | Auth   | Description                        |
|--------|-------------------------|--------|------------------------------------|
| GET    | `/images/{id}`          | Access | Image file, `size` parameter below |
| GET    | `/images/{id}/download` | Access | Same, as attachment                |

`size`: `large` (default, WebP max 640px), `thumbnail` (WebP max 80px), `jpeg` (JPEG max 1200px),
`original` (PNG max 3000px, only stored for song and album covers).
Uploads are deduplicated: uploading a byte-identical image returns the existing `imageID`. An image is deleted
once nothing references it anymore. `image.pHash` stores a 64 bit difference hash for finding similar images
(`ImageController::hashDistance()`).

### Lyrics and descriptions

Long texts are stored in their own tables and only referenced by ID from songs (`lyricsID`) and albums, artists and
labels (`descriptionID`), so lists stay small. Fetch the text when it is shown. They are created through the `lyrics` /
`description` parameter of the owner's `POST` endpoint and deleted together with the owner.

| Method | Route                | Auth   | Description                                                                              |
|--------|----------------------|--------|------------------------------------------------------------------------------------------|
| GET    | `/lyrics/{id}`       | Access | `{"lyricsID", "lyrics", "synced"}`, `synced` is true if the text contains LRC timestamps |
| GET    | `/descriptions/{id}` | Access | `{"descriptionID", "description"}`                                                       |

### Audio

| Method | Route                  | Auth   | Description                                                         |
|--------|------------------------|--------|---------------------------------------------------------------------|
| GET    | `/audio/{id}`          | Access | Audio file, `format`: `opus` (default) or `flac`. Supports `Range`  |
| GET    | `/audio/{id}/download` | Access | As attachment named `Artists - Title.flac`, `format` default `flac` |
| GET    | `/audio/{id}/info`     | Access | `{"audioID", "bitDepth", "sampleRate", "formats"}`                  |

## Storage layout

Below the data directory (`data/`, or `BEATSTREAM_DATA_DIR`), which is not reachable over HTTP:

| What   | Path                                                  |
|--------|-------------------------------------------------------|
| Images | `images/{large,thumbnail,jpeg,original}/<random>.ext` |
| Audio  | `audio/{flac,opus}/<uniqid>.ext` (same as v1)         |
