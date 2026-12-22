# BeatStream API v1

The routes are defined in `api/v1/routes.php`, every route has its own file in `api/v1/endpoints/`. The endpoints use
the controllers in `controller/` and the objects in `objects/` (the JSON shape of each model). The database schema is
built by the migrations in `database/migrations/`.

See also [ARCHITECTURE.md](ARCHITECTURE.md), [DATABASE.md](DATABASE.md), [FRONTEND.md](FRONTEND.md) and
[RECOMMENDATIONS.md](RECOMMENDATIONS.md).

## Conventions

- **Base URL:** `/api/v1`
- **Media is referenced by ID only.** Songs, albums, artists, playlists, users and labels contain an `imageID`,
  songs an `audioID`. Fetch the files through [`/images/{id}`](#images) and [`/audio/{id}`](#audio).
  File names are never exposed.
- **Dates** are `YYYY-MM-DD` strings, **durations** are integer milliseconds.
- **Input** can be sent as `multipart/form-data`, `application/x-www-form-urlencoded`, JSON
  (`Content-Type: application/json`) or query parameters (body values win). File uploads require multipart, or a
  [chunked upload](#chunked-uploads) for large files. Clients that can only send `POST` can send `PATCH`, `PUT` and
  `DELETE` requests as `POST` with the header `X-HTTP-Method-Override: PATCH` (or `PUT`/`DELETE`). `HEAD` is handled
  like `GET`.
- **IDs** are random strings of 7 lowercase alphanumeric characters (e.g. `"ab3xz9k"`). They are case-insensitive,
  input in uppercase is accepted. A route parameter that is neither an ID nor `LM` gives 404. Lists (`artistIDs`,
  `songIDs`) accept `ids[]=ab3xz9k&ids[]=qw7pl2m`, a JSON array or `"ab3xz9k,qw7pl2m"`.
  Booleans accept `true/false`, `1/0`, `yes/no`, `on/off`.
- **Responses:** reads return the object / array directly. Writes return
  `{"success": true, "message": "...", ...}` with the new IDs (e.g. `"songID"`), creating endpoints with status 201.
  Errors always return `{"success": false, "error": "..."}`. Unexpected errors (database errors, bugs) only contain a
  generic message and a reference, e.g. `"Internal server error (reference 1a2b3c4d)"`, whose details are in the
  server log (`docker compose logs`, search for the reference). Development servers (`display_errors` on) add the
  error message.

| Status | Meaning                                                                                          |
|--------|--------------------------------------------------------------------------------------------------|
| 400    | Missing or invalid parameter                                                                     |
| 401    | Not logged in, or invalid/expired API key                                                        |
| 403    | No access, not an admin, or not the owner of the resource                                        |
| 404    | Resource or endpoint not found                                                                   |
| 405    | Route exists, but not for this HTTP method (see the `Allow` header)                              |
| 409    | Conflict (duplicate username/email, song already added, possible duplicate song, unknown listen) |
| 410    | The chunked upload in `<field>Upload` has expired                                                |
| 416    | `Range` header outside the file                                                                  |
| 429    | Rate limit exceeded (release image, nginx), retry after `Retry-After` seconds                    |
| 500    | Server error (e.g. a failed conversion or audio analysis)                                        |
| 502    | ListenBrainz/Last.fm could not be reached                                                        |
| 503    | Last.fm is not set up on this server                                                             |

## Authentication

Every endpoint except `/auth/login`, `/auth/signup` and `/auth/logout` requires authentication, either

- a **session** created by `POST /auth/login`, or
- an **API key**, sent as `X-API-Key: <key>` header, `Authorization: Bearer <key>` header or `api_key` parameter.

Requests need a user with `hasAccess` (403 otherwise), except `GET /auth/me` and the [upload](#chunked-uploads)
endpoints. New accounts from `/auth/signup` have no access until an admin grants it. An API key only has admin rights
if it was created with `adminAccess` **and** its user still is an admin, and it stops working when its user loses
access. If an API key is sent, the session is ignored.

Passwords are hashed with Argon2id (`password_hash`, the PHP default if Argon2id is not available).

## Listing parameters

All list and search endpoints and `/artists/{id}/songs`, `/artists/{id}/albums`, `/labels/{id}/albums` and
`/users/{id}/playlists` accept (the other sub-lists, e.g. `/albums/{id}/songs`, return everything in their own order):

| Parameter   | Description                                                                                       |
|-------------|---------------------------------------------------------------------------------------------------|
| `sortBy`    | One of the sort keys listed per resource (case-insensitive)                                       |
| `sortOrder` | `asc` (default) or `desc`. Missing values (e.g. no release date) come first ascending, last desc. |
| `limit`     | Maximum number of results                                                                         |
| `offset`    | Number of results to skip, requires `limit`                                                       |
| `query`     | Search endpoints only. Every word must match one of the searched fields (case-insensitive).       |

`/random` endpoints accept `limit` (at least 1, at most 100).

`GET /songs`, `/albums`, `/artists` and `/playlists` also accept `sortBy=forYou` (the discover pages): what fits the
caller's taste and was not played recently or often comes first, with a random part. `seed` (any string, at most 64
characters, default today's date) keeps that order the same across pages, send the same value for every page of a
list. `sortOrder` is ignored. Only what can be recommended is listed: songs with audio that are not marked "not
interested" (directly or through an artist), and albums, artists and playlists containing such songs (`/playlists`:
the visible ones, without Liked Music). If the caller turned the recommendations off, the resource's default order is
used. With `sortBy=forYou`, `/albums` also accepts `includeSingles=false` to leave out singles. Every other list and
search endpoint returns 400 for `sortBy=forYou`. See [Recommendations](#recommendations).

## Data models

### Song

Sort keys: `songID`, `title` (default), `artistName` (first credited artist), `genre`, `releaseDate`, `length`,
`playcount`, `isrc`. Search matches title, artist names, exact ISRC and exact ID.

| Field         | Type             | Description                                    |
|---------------|------------------|------------------------------------------------|
| `songID`      | ID               |                                                |
| `title`       | string           |                                                |
| `artists`     | array of strings | Credited artist names, same order as below     |
| `artistIDs`   | array of IDs     |                                                |
| `genre`       | string \| null   |                                                |
| `releaseDate` | date \| null     |                                                |
| `songLength`  | integer          | Milliseconds                                   |
| `audioID`     | ID \| null       | See [Audio](#audio)                            |
| `imageID`     | ID \| null       | See [Images](#images)                          |
| `isrc`        | string \| null   |                                                |
| `lyricsID`    | ID \| null       | See [Lyrics](#lyrics-and-descriptions)         |
| `playcount`   | integer          | Number of plays, see [Plays](#plays)           |
| `bitDepth`    | integer \| null  | Audio bit depth, 24 or more shows the HD badge |
| `sampleRate`  | integer \| null  | Audio sample rate in Hz                        |

### Album

Sort keys: `albumID`, `title` (default), `artistName`, `releaseDate`, `isSingle`, `length`, `duration`,
`labelName`, `catalogNumber`, `playcount`. Search matches title, artist names, song titles, label name, exact catalog
number and exact ID.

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
| `playcount`     | integer          | Plays of its songs that were played from it  |

### Artist

Sort keys: `artistID`, `name` (default), `activeSince`, `userID`. Search matches name and exact ID.

| Field           | Type         | Description                                    |
|-----------------|--------------|------------------------------------------------|
| `artistID`      | ID           |                                                |
| `name`          | string       |                                                |
| `activeSince`   | date \| null | Moved back automatically to the earliest album |
| `descriptionID` | ID \| null   | See [Descriptions](#lyrics-and-descriptions)   |
| `imageID`       | ID \| null   |                                                |
| `userID`        | ID \| null   | Linked user account                            |

### Playlist

Sort keys: `playlistID`, `name` (default), `length`, `duration`, `creatorID`, `creatorName`.
Search matches name, creator username and exact ID.

| Field         | Type                    | Description                                                    |
|---------------|-------------------------|----------------------------------------------------------------|
| `playlistID`  | ID                      |                                                                |
| `name`        | string                  |                                                                |
| `songIDs`     | array of IDs            | Playlist order (Liked Music: most recently added first)        |
| `length`      | integer                 | Number of songs (calculated)                                   |
| `duration`    | integer                 | Total milliseconds (calculated)                                |
| `imageID`     | ID \| null              |                                                                |
| `creatorID`   | ID \| null              |                                                                |
| `creatorName` | string \| null          |                                                                |
| `isPublic`    | boolean                 | Private playlists are only visible to their creator and admins |
| `kind`        | `"normal"` \| `"likes"` | `likes` is the creator's Liked Music, see below                |

Every user has exactly one **Liked Music** playlist (`kind` `likes`). It is created with the user, private by default,
sorted by the date songs were added (newest first), and can't be deleted or renamed. Instead of its ID, `LM` can be
used in every playlist route for the caller's own Liked Music, e.g. `GET /playlists/LM` or
`POST /playlists/LM/songs` (= like a song).

### User

Sort keys: `userID`, `username` (default), `email` (admins only), `hasAccess`, `isAdmin`, `isArtist`.
Search matches username and exact ID, for admins also email.

| Field                    | Type       | Description                                                                |
|--------------------------|------------|----------------------------------------------------------------------------|
| `userID`                 | ID         |                                                                            |
| `username`               | string     |                                                                            |
| `hasAccess`              | boolean    |                                                                            |
| `isAdmin`                | boolean    |                                                                            |
| `isArtist`               | boolean    | Set automatically when an artist profile is linked                         |
| `imageID`                | ID \| null |                                                                            |
| `email`                  | string     | Only included for the user themselves and for admins                       |
| `recommendationsEnabled` | boolean    | Same. `false`: no recommendations, see [Recommendations](#recommendations) |
| `historyPaused`          | boolean    | Same. `true`: plays are not added to the user's [history](#history)        |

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

| Method | Route                | Auth   | Description                                                                               |
|--------|----------------------|--------|-------------------------------------------------------------------------------------------|
| GET    | `/songs`             | Access | List songs                                                                                |
| GET    | `/songs/search`      | Access | Search songs                                                                              |
| GET    | `/songs/random`      | Access | Random songs (default 20)                                                                 |
| GET    | `/songs/{id}`        | Access | Single song                                                                               |
| GET    | `/songs/{id}/album`  | Access | `{"album": Album, "index": n}`, the earliest album containing the song, see below         |
| GET    | `/songs/{id}/albums` | Access | All albums containing the song, earliest release first                                    |
| POST   | `/songs/{id}/listen` | Access | Start a listen, see [Plays](#plays)                                                       |
| POST   | `/songs/{id}/play`   | Access | Complete a listen and record the play, see [Plays](#plays)                                |
| POST   | `/songs`             | Access | Create a song, see below                                                                  |
| PATCH  | `/songs/{id}`        | Admin  | Edit the song, see below                                                                  |
| DELETE | `/songs/{id}`        | Admin  | Delete the song, its plays, lyrics, audio and image (if unused). Updates albums/playlists |

`GET /songs/{id}/album`: `index` is the song's position on the album (from 0), 404 if the song is on no album.

`POST /songs` (multipart): `title`*, `artistIDs`*, `genre`*, `releaseDate`*, `audio`* (lossless file, e.g. FLAC or
WAV, converted to every [audio format](#audio)), `image` (file) or `imageID` (reuse an existing image), `isrc`,
`lyrics` (plain text or LRC, see [Lyrics](#lyrics-and-descriptions)). Non-admins must be one of the credited artists
(403). Returns `songID`, `audioID`, `imageID`.

Songs that may already exist in another quality (the Chromaprint fingerprint of the audio is compared with the songs
of about the same length):

- `checkDuplicates=true`: if the audio is the same recording as existing songs, nothing is saved and the response is
  `409` with `duplicates` (`[{"song": Song, "similarity": 0.8..1}]`, best match first; 1 = identical, two mixes of a
  track that share most of the audio reach about 0.9) and `upload` (`bitDepth`, `sampleRate`, `duration`,
  `effectiveBitDepth`: bits really used, `ultrasonicLevel`: dBFS above 25 kHz, below -100 the file was probably
  converted up from 44.1/48 kHz). Send the request again without `checkDuplicates`, or with `replaceSongID`.
- `replaceSongID`: instead of creating a song, the audio of that song is replaced by `audio` (plays, likes, playlists
  and everything else stay; only the other fields of the request are ignored). Non-admins must be credited on that
  song. Returns `songID`, `audioID` and `replaced: true`.

`PATCH /songs/{id}` (multipart for file uploads, or JSON/form-encoded): all fields optional, omitted fields are kept,
optional fields sent empty are cleared. `title`, `artistIDs` (replaces the credits in the given order), `genre`,
`releaseDate`, `isrc`, `lyrics`, `image` (file) or `imageID`, `removeImage` (boolean), `audio` (file: new audio for the
song, e.g. a higher resolution version; plays, likes and playlists stay). The previous image and audio are deleted if
unused. Returns the updated Song.

The `PATCH` endpoints of albums, artists, labels and users below work the same way and return the updated object.

#### Plays

Plays are recorded in two steps, so they can't be forged by calling a single endpoint:

1. `POST /songs/{id}/listen` when playback begins: `albumID` (the album the song is played from; without it, or if the
   album doesn't contain the song, the song's earliest album is used). Returns `listenID` and `requiredSeconds`, and
   sends "now playing" to the caller's [scrobbling services](#scrobbling). Starting a listen replaces the caller's
   previous unfinished one, a user can only listen to one song at a time.
2. `POST /songs/{id}/play` once the song was listened to for `requiredSeconds`: `listenID`*. Half of the song's length,
   at most 4 minutes (the ListenBrainz/Last.fm rule). Stores the play with the caller and the time in the `plays`
   table, which song and album `playcount`s are counted from, and submits it to the caller's scrobbling services.
   400 if the listen was started less than `requiredSeconds` ago (3 seconds tolerance), 409 if the listen is unknown,
   belongs to another song, was already completed or was replaced by a newer one.

Unfinished listens are deleted after two days (`cleanupJob.php`).

A listen that is replaced by one of another song before it counted is stored as a skip (a weak "not now" for the
[recommendations](#recommendations)). While the user's history is paused (`historyPaused`), plays are stored without
the user (they still count for the song and album and are scrobbled) and no skips are stored.

### Albums

| Method | Route                | Auth   | Description                                                |
|--------|----------------------|--------|------------------------------------------------------------|
| GET    | `/albums`            | Access | List albums                                                |
| GET    | `/albums/search`     | Access | Search albums                                              |
| GET    | `/albums/random`     | Access | Random albums, singles excluded (default 3)                |
| GET    | `/albums/{id}`       | Access | Single album                                               |
| GET    | `/albums/{id}/songs` | Access | The album's songs in track order                           |
| POST   | `/albums`            | Access | Create an album, see below                                 |
| PATCH  | `/albums/{id}`       | Admin  | Edit the album, see below                                  |
| DELETE | `/albums/{id}`       | Admin  | Delete the album and its image (if unused), songs are kept |

`POST /albums`: `title`*, `artistIDs`*, `releaseDate`*, `songIDs`, `isSingle` (default `false`), `description`,
`labelID`, `catalogNumber`, `image` (file) or `imageID`. Non-admins must be one of the credited artists (403).
`length` and `duration` are calculated from the songs. Returns `albumID`, `imageID`.

`PATCH /albums/{id}`: `title`, `artistIDs`, `songIDs` (replaces the track list in the given order, send an empty value
to clear), `releaseDate`, `isSingle`, `description`, `labelID` (empty: no label), `catalogNumber`, `image` (file) or
`imageID`, `removeImage`. Plays of songs that are removed from the album no longer count for the album.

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
| PATCH  | `/artists/{id}`        | Admin  | Edit the artist, see below                                       |
| DELETE | `/artists/{id}`        | Admin  | Delete the artist, see below                                     |

`POST /artists`: `name`*, `userID` (defaults to the caller, other users admin only), `description`,
`activeSince`, `image` (file) or `imageID`. A user can only have one artist profile (409). Returns `artistID`,
`imageID`.

`PATCH /artists/{id}`: `name`, `activeSince`, `description`, `userID` (empty: no linked user; 409 if the user already
has another artist profile), `image` (file) or `imageID`, `removeImage`.

Deleting an artist deletes the songs and albums on which they are the **only** credited artist. On collaborations
only their credit is removed.

### Playlists

| Method | Route                            | Auth            | Description                                         |
|--------|----------------------------------|-----------------|-----------------------------------------------------|
| GET    | `/playlists`                     | Access          | List playlists                                      |
| GET    | `/playlists/search`              | Access          | Search playlists                                    |
| GET    | `/playlists/random`              | Access          | Random public and own playlists, no Liked Music (3) |
| GET    | `/playlists/{id}`                | Access          | Single playlist                                     |
| GET    | `/playlists/{id}/songs`          | Access          | The playlist's songs in order                       |
| POST   | `/playlists`                     | Access          | Create, see below                                   |
| POST   | `/playlists/{id}/songs`          | Creator / Admin | Append song: `songID`* (409 if it already is in it) |
| DELETE | `/playlists/{id}/songs/{songID}` | Creator / Admin | Remove a song (404 if it isn't in it)               |
| PATCH  | `/playlists/{id}`                | Creator / Admin | Edit, see below                                     |
| DELETE | `/playlists/{id}`                | Creator / Admin | Delete the playlist (403 for Liked Music)           |

`{id}` can be `LM` for the caller's Liked Music. Private playlists of other users are reported as not found (404),
except to admins. Lists and searches return the public playlists and the caller's own ones; admins can pass
`includePrivate=true` to get every playlist (403 for everyone else).

`POST /playlists`: `name`*, `songIDs`, `isPublic` (default `false`), `creatorID` (defaults to the caller, other users
admin only), `image` (file) or `imageID`. Returns `playlistID`, `imageID`.

`PATCH /playlists/{id}` (multipart for image uploads, or JSON/form-encoded): all fields optional, omitted fields are
kept. `name`, `isPublic`, `songIDs` (replaces all songs in the given order, send an empty value to clear, songs that
stay keep the date they were added), `image` (file) or `imageID`, `removeImage` (boolean, back to the default image).
The creator can't be changed, and neither can the name and image of Liked Music (400). 404 if one of the songs doesn't
exist. The previous image is deleted if unused. Returns `playlistID`, `imageID`, `isPublic`.

### Labels

| Method | Route                 | Auth   | Description                                                                       |
|--------|-----------------------|--------|-----------------------------------------------------------------------------------|
| GET    | `/labels`             | Access | List labels                                                                       |
| GET    | `/labels/search`      | Access | Search labels                                                                     |
| GET    | `/labels/{id}`        | Access | Single label                                                                      |
| GET    | `/labels/{id}/albums` | Access | Albums released on the label (album sort keys, newest first)                      |
| POST   | `/labels`             | Admin  | `name`*, `description`, `image` (file) or `imageID`. Returns `labelID`, `imageID` |
| PATCH  | `/labels/{id}`        | Admin  | `name`, `description`, `image`, `imageID`, `removeImage`                          |
| DELETE | `/labels/{id}`        | Admin  | Delete the label, its albums are kept without label                               |

### Users

| Method | Route                   | Auth   | Description                                                                          |
|--------|-------------------------|--------|--------------------------------------------------------------------------------------|
| GET    | `/users`                | Access | List users                                                                           |
| GET    | `/users/search`         | Access | Search users                                                                         |
| GET    | `/users/{id}`           | Access | Single user                                                                          |
| GET    | `/users/{id}/playlists` | Access | Playlists created by the user (playlist sort keys), see below                        |
| POST   | `/users`                | Admin  | `username`*, `email`*, `password`*, `hasAccess`, `isAdmin`, `image`, see below       |
| PATCH  | `/users/{id}`           | Admin  | `username`, `email`, `newPassword`, `image`, `imageID`, `removeImage`, see below     |
| PATCH  | `/users/{id}/access`    | Admin  | `access`* (boolean), 403 for the own account                                         |
| PATCH  | `/users/{id}/admin`     | Admin  | `admin`* (boolean), 403 for the own account                                          |
| DELETE | `/users/{id}`           | Admin  | Delete the user, their playlists, artist profile, API keys and scrobbling, see below |

`POST /users` returns `userID` and `imageID`, 409 if the username or email is taken.

`GET /users/{id}/playlists` only returns the public playlists, unless the user is the caller or the caller is an admin.
Deleting a user deletes their artist profile like [`DELETE /artists/{id}`](#artists) (with the songs and albums only
they are credited on), and keeps their plays (without the user), so the play counts of other songs don't change.

### Authentication

| Method | Route          | Auth      | Description                                                                                                    |
|--------|----------------|-----------|----------------------------------------------------------------------------------------------------------------|
| POST   | `/auth/login`  | –         | `email`*, `password`*. Starts a session, returns `{"success", "user"}`. 401 if wrong                           |
| POST   | `/auth/logout` | –         | Ends the session                                                                                               |
| POST   | `/auth/signup` | –         | `username`*, `email`*, `password`*, `image` (file). Account has no access yet. 403 if registration is disabled |
| GET    | `/auth/me`     | Logged in | The current user incl. the private fields, `artistID` and `viaApiKey`                                          |
| PATCH  | `/auth/me`     | Access    | Edit the own account, see below                                                                                |

`/auth/signup` returns `userID`, 409 if the username or email is taken. Registration is disabled with
`BEATSTREAM_ALLOW_REGISTRATION=false`.

`PATCH /auth/me` (multipart for image uploads, or JSON/form-encoded): all fields optional, omitted fields are kept.
`username`, `email`, `newPassword`, `image` (file), `removeImage` (boolean). Changing `email` or setting
`newPassword` requires `currentPassword` (400 if missing, 403 if wrong). `recommendationsEnabled` and `historyPaused`
(booleans) don't need it. Access and admin flags can't be changed here. 409 if the username or email is taken.
Returns `{"success", "message", "user"}` with the updated user.
`PATCH /users/{id}` (admins) accepts `recommendationsEnabled` and `historyPaused` as well, and also returns 409 for a
taken username or email.

### API keys

| Method | Route       | Auth          | Description                                                                                                   |
|--------|-------------|---------------|---------------------------------------------------------------------------------------------------------------|
| GET    | `/api-keys` | Access        | The own keys: `[{"apiKey", "canExpire", "expirationDate", "adminAccess", "expired"}]`                         |
| POST   | `/api-keys` | Access        | `canExpire` (default `true`), `expiresAt` (default in 30 days), `adminAccess` (admins only). Returns `apiKey` |
| DELETE | `/api-keys` | Owner / Admin | `key`*, the key to delete (`api_key` is reserved for authenticating the request)                              |

Keys are 64 hex characters. `expiresAt` is any date/time PHP can parse and must be in the future, it is ignored with
`canExpire=false` (`expirationDate` is `null` then). Deleting another user's key as non-admin gives 404.

### Scrobbling

Users can submit their plays to ListenBrainz and Last.fm (see `docs/INSTALL.md` for the server settings). Tokens are
stored encrypted and never returned.

| Method | Route                            | Auth   | Description                                                                           |
|--------|----------------------------------|--------|---------------------------------------------------------------------------------------|
| GET    | `/integrations`                  | Access | State of both services, see below                                                     |
| PUT    | `/integrations/listenbrainz`     | Access | Connect ListenBrainz: `token`*, `apiUrl` (default `https://api.listenbrainz.org`)     |
| GET    | `/integrations/lastfm/authorize` | Access | `callback`*: page Last.fm redirects back to. Returns `{"url"}` to open (session only) |
| PUT    | `/integrations/lastfm`           | Access | Connect Last.fm: `token`* and `state`* from the redirect, see below                   |
| PATCH  | `/integrations`                  | Access | `service`* (`listenbrainz`/`lastfm`), `enabled`*: pause or resume scrobbling          |
| DELETE | `/integrations`                  | Access | `service`*: disconnect                                                                |

`GET /integrations` returns `{"available", "listenbrainz": {...}, "lastfm": {...}}`. `available` is `false` if the
server has no `BEATSTREAM_SECRET_KEY`. Each service has `available` (supported by this server), `connected`,
`remoteUsername`, `isEnabled`, `lastError`, `lastErrorAt` and `connectedAt`; ListenBrainz also `apiUrl`,
`defaultApiUrl` and `allowedHosts` (servers this BeatStream server allows, `null` = any).

`PUT /integrations/listenbrainz` checks the token with the server first (400 if it is rejected or the server is not
allowed, 502 if it can't be reached). `apiUrl` is the API root of a self-hosted server, e.g. `http://192.168.1.10:8100`.
The connect endpoints return `{"success", "message"}` plus the `GET /integrations` fields.

Last.fm: the browser opens the URL from `/integrations/lastfm/authorize`, Last.fm redirects to `callback` with
`lastfmState` and `token` parameters, which are sent to `PUT /integrations/lastfm` as `state` and `token`. The state
is bound to the session, valid for 15 minutes and can be used once (403 otherwise). `/integrations/lastfm/authorize`
returns 403 when called with an API key and 503 if Last.fm is not set up on the server.

`PATCH` and `DELETE /integrations` return 404 if the service is not connected. Plays of the time scrobbling was paused
are not submitted later.

Plays that could not be submitted are retried with a growing delay (with the user's next play and by `cleanupJob.php`)
and given up after 15 attempts or when the service rejects them. The reason is shown in `lastError`.

### Recommendations

Built from how songs sound (embeddings computed by the analyzer service, `docker/analyzer/README.md`) and the caller's
history (plays, Liked Music, own playlists, skips, "not interested"). Users with `recommendationsEnabled = false` get
no mixes from `/recommendations/mixes` (`/recommendations/mix` returns 404), no songs from `/recommendations/radio`,
random songs as quick picks and the default order instead of `sortBy=forYou`. The web player doesn't offer autoplay
and radio to them.

| Method | Route                             | Auth   | Description                                                                               |
|--------|-----------------------------------|--------|-------------------------------------------------------------------------------------------|
| GET    | `/recommendations/quick-picks`    | Access | `limit` (1–50, default 20): the songs of the home page, `[Song]`, see below               |
| GET    | `/recommendations/mixes`          | Access | The mixes of the home page: `[{"key", "title", "subtitle", "imageIDs"}]`                  |
| GET    | `/recommendations/mix`            | Access | `key`*: `{"key", "title", "songs": [Song]}`, 404 if the mix doesn't exist (anymore)       |
| GET    | `/recommendations/radio`          | Access | `songIDs`* (oldest first), `exclude`, `limit` (1–50, default 20): `[Song]`                |
| GET    | `/recommendations/status`         | Access | Analyzer progress: `songs`, `analyzed`, `pending`, `failed`, `clusters`, `lastAnalyzedAt` |
| GET    | `/recommendations/not-interested` | Access | `[{"type": "song"\|"artist", "addedAt", "song"\|"artist"}]`, newest first                 |
| POST   | `/recommendations/not-interested` | Access | `songID` or `artistID`: never recommend it (radio, mixes, quick picks, `forYou`)          |
| DELETE | `/recommendations/not-interested` | Access | `songID` or `artistID`: recommend it again                                                |

`limit` values outside 1–50 are clamped. The `not-interested` endpoints need exactly one of `songID` and `artistID`
(400 otherwise, 404 if the song or artist doesn't exist) and accept `userID` (admins only) to manage another user's
list. An artist marked "not interested" hides all songs they are credited on.

Mixes: `supermix`, `discover` (songs the user hasn't heard), `replay` (most played) and `style-<clusterID>-<hash>`
(one per sound the user listens to, at most 6). A mix is only listed if it has at least 8 songs, `imageIDs` are up to
4 covers. Their songs (at most 40) are loaded with `/recommendations/mix?key=...` and differ on every call. The style
clusters are rebuilt after uploads, a `style-` key of an older page then returns 404 if its cluster got another name
(sound). The home page shows albums (no singles) with `sortBy=forYou`, `includeSingles=false` and a random `seed`, so
they change on every visit.

Quick picks (like YouTube Music's) reflect what the user listens to right now: mostly songs they played recently or
older ones of the artists they currently listen to, plus 2 unheard songs of those artists. The song that just played
is left out for a while. With little history, songs that fit their taste fill up. Random songs with recommendations
off.

`/recommendations/radio` returns songs that sound like the given ones (only the last 10 are used, the last counts
most), fit the user's taste and are spread over artists, without the given songs and `exclude` (e.g. the queue, the
last 500 IDs are used). Songs that are not analyzed yet are continued with songs of the same artists. The web player
uses it for "Start radio" and to continue playing when the queue ends (autoplay, *Settings → Playback*).

### History

The caller's plays. Admins can pass `userID` to see and edit another user's history.

| Method | Route            | Auth   | Description                                                                                        |
|--------|------------------|--------|----------------------------------------------------------------------------------------------------|
| GET    | `/history`       | Access | The plays, newest first: `limit` (1–200, default 50), `offset`, `summary` (boolean), see below     |
| DELETE | `/history`       | Access | `playIDs` (list), or `from`/`to` (`YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS`, inclusive), or `all=true` |
| DELETE | `/history/skips` | Access | Forget all skipped songs. Returns `skips` (the number deleted)                                     |

`GET /history` returns `{"total", "items": [{"playID", "playedDate", "albumID", "song": Song}]}`. `playID` is an
integer, `playedDate` a `YYYY-MM-DD HH:MM:SS` string. `summary=true` adds
`"summary": {"plays", "skips", "notInterested", "oldestPlay"}`.

Deleting removes the plays for good, so song and album play counts go down too. `playIDs` are those integers (plays of
other users are ignored), the response contains `plays` (the number deleted). `from` and `to` can be used alone, a
date as `to` includes the whole day. A range or `all` also deletes the skips of that time and returns `plays` and
`skips`. Plays waiting to be scrobbled are not sent anymore, already scrobbled ones stay on ListenBrainz/Last.fm.

### Images

| Method | Route                   | Auth   | Description                                  |
|--------|-------------------------|--------|----------------------------------------------|
| GET    | `/images/{id}`          | Access | Image file, `size` parameter below           |
| GET    | `/images/{id}/download` | Access | Same, as attachment named `image-<id>.<ext>` |

`size`: `large` (default, WebP max 640px), `thumbnail` (WebP max 80px), `jpeg` (JPEG max 640px),
`original` (lossless PNG max 9000px, only stored for song and album covers, 404 for other images).
Uploads are deduplicated: uploading a byte-identical image returns the existing `imageID` (for a song or album cover
only if that image has an `original`). An image is deleted once nothing references it anymore. `image.pHash` stores a
64 bit difference hash for finding similar images (`ImageController::hashDistance()`, not used by any endpoint yet).

### Lyrics and descriptions

Long texts are stored in their own tables and only referenced by ID from songs (`lyricsID`) and albums, artists and
labels (`descriptionID`), so lists stay small. Fetch the text when it is shown. They are set through the `lyrics` /
`description` parameter of the owner's `POST` and `PATCH` endpoints and deleted together with the owner.

Line breaks are stored as `\n`. Whitespace at the end of every line and before/after the whole text is removed,
everything else (indentation, empty lines, LRC timestamps) is stored as sent. A text that is empty afterwards removes
the lyrics / description.

| Method | Route                | Auth   | Description                                                                              |
|--------|----------------------|--------|------------------------------------------------------------------------------------------|
| GET    | `/lyrics/{id}`       | Access | `{"lyricsID", "lyrics", "synced"}`, `synced` is true if the text contains LRC timestamps |
| GET    | `/descriptions/{id}` | Access | `{"descriptionID", "description"}`                                                       |

### Audio

| Method | Route                  | Auth   | Description                                                                       |
|--------|------------------------|--------|-----------------------------------------------------------------------------------|
| GET    | `/audio/{id}`          | Access | Audio file, `format` below (default `opus-high`). Supports `Range`                |
| GET    | `/audio/{id}/download` | Access | As attachment named `Artists - Title.flac` (`.opus`), `format` default `flac-max` |
| GET    | `/audio/{id}/info`     | Access | `{"audioID", "bitDepth", "sampleRate", "formats"}`                                |
| GET    | `/audio/{id}/analysis` | Access | `{"audioID", "loudness", "samplePeak", "waveform"}`, see below. 500 if it fails   |

| `format`      | Content                                                                                           |
|---------------|---------------------------------------------------------------------------------------------------|
| `flac-max`    | FLAC in the original bit depth and sample rate (old name: `flac`)                                 |
| `flac-normal` | FLAC with at most 16 bit / 44.1 kHz. The same file as `flac-max` if the original isn't above that |
| `opus-high`   | Opus 128 kbps VBR (old name: `opus`)                                                              |
| `opus-medium` | Opus 80 kbps VBR                                                                                  |
| `opus-low`    | Opus 32 kbps VBR                                                                                  |

If the requested format is missing, the closest available one is delivered instead: another Opus quality, then FLAC.
Lossless requests never get Opus. The `X-Audio-Format` response header names the delivered format, `formats` in
`/info` lists the formats available without fallback.

`/analysis` is measured from the `flac-max` file and used by the player for volume normalization and the waveform seek
bar: `loudness` is the integrated loudness in LUFS (EBU R128), `samplePeak` the highest sample in dBFS (both `null`
if they could not be measured), `waveform` 500 integers 0..100, the loudness of each section relative to the loudest
one. Uploads are analyzed right away. Audio uploaded before the analysis existed is analyzed on its first request (about
a second per 5 minutes of audio), or all at once with `php tools/analyze_audio.php`.

### Chunked uploads

Files can also be uploaded in chunks before the actual request, so no single request is larger than a chunk. Reverse
proxies limit the request size (Cloudflare: 100 MB), which lossless audio easily exceeds. `components/api.js` does this
automatically for files above 16 MiB (`tools/bulk_import.mjs` as well).

| Method | Route           | Auth  | Description                                                                                                             |
|--------|-----------------|-------|-------------------------------------------------------------------------------------------------------------------------|
| POST   | `/uploads`      | Login | `name`* (file name, its extension matters), `size`* (bytes). Returns `{"uploadID", "chunkSize", "chunks"}` (201)        |
| PUT    | `/uploads/{id}` | Owner | `index`* (query parameter), body: the raw bytes of chunk `index`. Returns `{"index", "received", "chunks", "complete"}` |
| DELETE | `/uploads/{id}` | Owner | Cancels the upload                                                                                                      |

1. `POST /uploads` with the file's name and size.
2. Send every chunk with `PUT /uploads/{id}?index=N` (`Content-Type: application/octet-stream`): chunk `N` contains
   the bytes `N * chunkSize` up to `(N + 1) * chunkSize` (the last one is shorter). Chunks can be sent in any order and
   in parallel, a failed chunk is simply sent again.
3. In the actual request, send `<field>Upload=<uploadID>` instead of the file field, e.g. `audioUpload` instead of
   `audio` for `POST /songs`. Every endpoint that accepts a file accepts this.

The upload is deleted after a request used it successfully. After an error response it is kept, so the corrected
request can be sent again with the same `uploadID`. An upload that is incomplete, unknown or expired returns 400 / 410.
Uploads expire a day after their last chunk, files can be at most 2 GiB and a user can have 10 uploads at a time.
The chunk size is set by the server (`BEATSTREAM_UPLOAD_CHUNK_SIZE` in MiB, default 32).

## Storage layout

Below the data directory (`data/`, or `BEATSTREAM_DATA_DIR`), which is not reachable over HTTP:

| What                        | Path                                                                                                      |
|-----------------------------|-----------------------------------------------------------------------------------------------------------|
| Images                      | `images/{large,thumbnail,jpeg,original}/<random>.ext`                                                     |
| Audio                       | `audio/{flac,flac-normal,opus,opus-medium,opus-low}/<random>.ext` (`flac` = FLAC Max, `opus` = Opus High) |
| Chunked uploads in progress | `uploads/<uploadID>/` (see [Chunked uploads](#chunked-uploads))                                           |
