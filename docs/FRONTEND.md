# BeatStream web frontend

The web frontend is a set of PHP pages that render a static HTML shell, plus vanilla JavaScript that loads all data
from the REST API (`/api/v1`, see [DOCUMENTATION.md](DOCUMENTATION.md)). There is no build step and no framework.
Third-party code: Bootstrap 5.3.8 (CSS and JS bundle from jsDelivr), a local subset of Bootstrap Icons and the
self-hosted Inter font.

The backend and the request lifecycle are described in [ARCHITECTURE.md](ARCHITECTURE.md), the schema in
[DATABASE.md](DATABASE.md), the recommendation engine in [RECOMMENDATIONS.md](RECOMMENDATIONS.md).

| Path                                                                                         | Contents                                            |
|----------------------------------------------------------------------------------------------|-----------------------------------------------------|
| `index.php`, `account/`, `admin/`, `create/`, `discover/`, `search/`, `view/`, `blocked.php` | Pages                                               |
| `components/*.php`                                                                           | Layout parts (top bar, sidebar, player, admin bars) |
| `components/*.html`                                                                          | `<template>`s of the song and collection cards      |
| `components/*.js`, `addMenuContent.js`                                                       | Shared scripts                                      |
| `discover/discover.js`, `create/releaseForm.js`, `account/settings.js`, `account/history.js` | Scripts of one page or page group                   |
| `mainStyle.css`, `playerStyle.css`                                                           | Styles                                              |
| `assets/`                                                                                    | Icons, Inter font, logos and default images         |

## Page structure

`globals.php` is loaded before every page by PHP-FPM (`auto_prepend_file` in `docker/php/fpm-pool.*.conf`), so pages
call its functions without a `require`. `includeComponent($path, $variables)` extracts `$variables` and
`require_once`s `components/$path` (a component is included at most once per page). A missing file prints
"Component not found".

Pages do almost no server-side work. They don't query the database and don't check the session. The only PHP values
are `$GLOBALS['PROJECT_ROOT']` (URL prefix, empty by default), `registrationEnabled()` (sign up button and form), the
search term echoed into the top bar and the sidebar highlight of `view/playlist.php?id=LM`. Everything else is filled
in by JavaScript.

A page that plays music looks like this:

```php
<!Doctype html>
<html lang="en" data-bs-theme="dark">
<head>
	<!-- meta, <title>, Bootstrap CSS (CDN), favicon.ico, mainStyle.css -->
</head>
<body>
<?php includeComponent('topBar.php'); ?>
<div class="container-fluid">
	<div class="row">
		<?php includeComponent('sidebar.php', ['activePage' => 'discover']); ?>
		<main class="main col-md">...</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php includeComponent('player.php'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<?php includeComponent('song-card-template.html'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<script>
	(async () => {
		await Api.requireAccess();
		await loadSongs('songs/random', {containerId: 'song-list'});
	})();
</script>
</body>
</html>
```

| Component                                   | Variables                                                     | Description                                                                                                                                                                                                                                          |
|---------------------------------------------|---------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `components/topBar.php`                     |                                                               | Must be the first thing in `<body>`. Sets `window.PROJECT_ROOT`, loads `api.js`, `likes.js` and `icons.css`. Logo, search form (GET `search/index.php?q=...&c=all`), streaming quality select, account area. `topBar.js` fills the account dropdown. |
| `components/sidebar.php`                    | `$activePage`: `home`, `discover`, `create`, `admin`, `likes` | Home, Discover, Create. An inline script shows Admin for admins and Liked Music (`view/playlist.php?id=LM`) for users with access. The active link uses the `-fill` icon.                                                                            |
| `components/player.php`                     |                                                               | Player bar, cover panel, queue panel and `<audio id="audioPlayer">`. Loads `playerStyle.css`, `audioEngine.js`, `spectrum.js`, `waveformSeekbar.js` and `player.js`. Only on pages that play music.                                                  |
| `components/adminNavBar.php`                | `$activePage`: `view`, `add`                                  | Links to `admin/view/` and `admin/add/`.                                                                                                                                                                                                             |
| `components/adminTabBar.php`                | `$activePage` (tab key), `$currentNavigation` (`view`, `add`) | Tabs from `$adminTabs` (`song`, `artist`, `user`, `playlist`, `album`, `label`). Links `admin/view/{key}s.php` or `admin/add/{key}.php`.                                                                                                             |
| `components/song-card-template.html`        |                                                               | `<template id="song-card-template">` and a default `<div class="row g-3" id="song-list">` container.                                                                                                                                                 |
| `components/collection-card-templates.html` |                                                               | `album-card-template`, `playlist-card-template` and `artist-card-template`.                                                                                                                                                                          |

Script order matters. `api.js` and `likes.js` come from the top bar, so every later script can use `Api` and
`Likes`. `player.js` creates `window.player` on `DOMContentLoaded`. Most shared scripts are classic scripts that put
one global on `window`. `formHandler.js`, `dynamicFields.js` and `dynamicSelect.js` are ES modules, imported by the
`<script type="module">` of the `admin/add/*` pages.

### Access checks

Every page is served to anyone. The API enforces all permissions, the checks on the pages only redirect and hide
content (which stays `d-none` until it is loaded).

- `await Api.requireAccess()` resolves with the current user. Otherwise it redirects and never resolves: not logged
  in to `account/login.php?redirect=<path>`, no `hasAccess` to `blocked.php`. With `{admin: true}`, non-admins go to
  `admin/blocked.php`.
- `Api.me()` returns the user from `GET /auth/me` or `null` (401). The promise is cached per page load,
  `Api.me({refresh: true})` loads it again.
- Login only follows `redirect` if it is a path on the same origin (`/` not followed by `/` or `\`).
- Further checks: release pages use `ReleaseForm.canCreateReleases(user)` (artist or admin), `create/editPlaylist.php`
  requires the creator or an admin, `account/history.php?userID=` requires an admin.

## Pages

"Access" means logged in with `hasAccess`. API paths are relative to `/api/v1`, `GET` unless stated.

| Page                                                           | Access           | Description                                                                                                                                      | API                                                                                                                            |
|----------------------------------------------------------------|------------------|--------------------------------------------------------------------------------------------------------------------------------------------------|--------------------------------------------------------------------------------------------------------------------------------|
| `index.php`                                                    | access           | Home. With recommendations on: quick picks, 3 albums sorted `forYou` without singles, mix cards. Otherwise random songs and albums.              | `recommendations/quick-picks` or `songs/random`, `albums` or `albums/random`, `recommendations/mixes`, `recommendations/mix`   |
| `account/login.php`                                            | anyone           | Login form. Goes to `redirect` or `loginSuccess.php`. Logged-in users are redirected right away.                                                 | `POST auth/login`                                                                                                              |
| `account/signup.php`                                           | anyone           | Sign up with optional picture. Without `registrationEnabled()` only a notice is rendered.                                                        | `POST auth/signup`                                                                                                             |
| `account/loginSuccess.php`                                     | logged in        | Welcome, notice if the account has no access yet.                                                                                                | `auth/me`                                                                                                                      |
| `account/logout.php`                                           | anyone           | Logs out, then goes home. Loads only `api.js`.                                                                                                   | `POST auth/logout`                                                                                                             |
| `account/edit.php`                                             |                  | Redirects to `account/settings.php#account`.                                                                                                     |                                                                                                                                |
| `account/profile.php`                                          | access           | Picture, name, email, own artist page or "become an artist", own playlists.                                                                      | `users/{id}/playlists`                                                                                                         |
| `account/settings.php`                                         | access           | `account/settings.js`, sections by URL hash, see [below](#accountsettingsjs).                                                                    | `auth/me`, `history`, `recommendations/*`, `integrations`, `api-keys`                                                          |
| `account/history.php`                                          | access           | `account/history.js`, see [below](#accounthistoryjs).                                                                                            | `history`, `DELETE history`                                                                                                    |
| `admin/index.php`, `admin/view/index.php`                      |                  | Redirect to `admin/view/songs.php`. `admin/add/index.php` redirects to `admin/add/song.php`.                                                     |                                                                                                                                |
| `admin/view/{songs,artists,albums,playlists,labels,users}.php` | admin            | Table with search and infinite scroll (`adminList.js`), edit dialog (`adminEditor.js`), delete. Users: toggle access/admin, link to the history. | `{type}/search`, `{type}/{id}`, `PATCH {type}/{id}`, `DELETE {type}/{id}`, `PATCH users/{id}/access`, `PATCH users/{id}/admin` |
| `admin/add/{song,artist,album,playlist,label,user}.php`        | admin            | Forms sent by `initForm()` to their `action`. Selects filled by `populateSelect()`, songs go through `DuplicateCheck`.                           | `POST {type}s`, `artists`, `songs`, `labels`, `users`                                                                          |
| `admin/blocked.php`, `blocked.php`                             | anyone           | Static "Access Denied" pages (not an admin / no access). `blocked.php` has a logout button and no sidebar.                                       |                                                                                                                                |
| `create/index.php`                                             | access           | Links to the create pages. Album and song only for artists and admins.                                                                           |                                                                                                                                |
| `create/artist.php`                                            | access           | Creates the user's artist profile (one per user).                                                                                                | `POST artists`                                                                                                                 |
| `create/song.php`                                              | artist or admin  | Song upload (`releaseForm.js`, `duplicateCheck.js`). Non-admins are the fixed first artist.                                                      | `artists`, `POST songs`                                                                                                        |
| `create/album.php`                                             | artist or admin  | Album from the songs of the selected artists, label, single flag. Opens the new album.                                                           | `artists`, `labels`, `artists/{id}/songs`, `POST albums`                                                                       |
| `create/playlist.php`                                          | access           | Name, image, songs. Opens the new playlist.                                                                                                      | `songs?sortBy=title`, `POST playlists`                                                                                         |
| `create/editPlaylist.php?id=`                                  | creator or admin | Available and selected song lists with add, remove, move up/down; name, public flag, image. Not for Liked Music.                                 | `playlists/{id}`, `playlists/{id}/songs`, `songs`, `PATCH playlists/{id}`                                                      |
| `discover/{songs,albums,artists,playlists}.php`                | access           | Infinite list with a sort select (`discover.js`). `discover/index.php` redirects to `songs.php`.                                                 | `songs`, `albums`, `artists`, `playlists` with `sortBy`, `sortOrder`, `limit=48`, `offset`, `seed`                             |
| `search/index.php?q=&c=`                                       | access           | `c` is `all`, `songs`, `artists`, `albums` or `playlists`. 2 rows per category, then "Show more" / "Load more" (`expandableList.js`).            | `{type}/search` with `query`, `limit=31`, `offset`                                                                             |
| `view/song.php?id=`                                            | access           | Song details, a playable card, albums containing the song.                                                                                       | `songs/{id}`, `songs/{id}/albums`                                                                                              |
| `view/album.php?id=`                                           | access           | Album details, label, description, track list. Songs are queued with the album (cover, `albumID`).                                               | `albums/{id}`, `albums/{id}/songs`, `descriptions/{id}`                                                                        |
| `view/artist.php?id=`                                          | access           | Songs, albums (large cards) and singles (compact cards), each limited by `ExpandableList`.                                                       | `artists/{id}`, `artists/{id}/songs`, `artists/{id}/albums`, `descriptions/{id}`                                               |
| `view/label.php?id=`                                           | access           | Albums and singles of the label, number of distinct songs.                                                                                       | `labels/{id}`, `labels/{id}/albums`, `descriptions/{id}`                                                                       |
| `view/playlist.php?id=`                                        | access           | Playlist or `id=LM` (Liked Music). Creator/admin: edit, make public/private, delete. Own Liked Music reloads on `likesChanged`.                  | `playlists/{id}`, `playlists/{id}/songs`, `PATCH playlists/{id}`, `DELETE playlists/{id}`                                      |

Pages with the player: `index.php`, `account/history.php`, `discover/*`, `search/index.php`, `view/*`. On all other
pages nothing plays. The player continues where it stopped on the next page that has it (see
[Persistence](#persistence)).

## Shared JavaScript

### `components/api.js`

The only way pages talk to the API. Defines `window.Api` and `window.ApiError` (`status`, `message` from the API's
`error` field, `data` with the parsed body). Also holds the JSDoc typedefs of the API objects (`Song`, `Album`,
`CurrentUser`, ...).

| Function                                                                                                           | Description                                                                                               |
|--------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------|
| `get(path, params)`, `post`, `patch`, `put`, `del(path, body)`                                                     | `path` relative to `/api/v1`. Resolves with the parsed JSON (`null` for an empty body).                   |
| `request(method, path, {params, body, onUploadProgress})`                                                          | Used by the above.                                                                                        |
| `me({refresh})`, `requireAccess({admin})`, `loginUrl()`                                                            | See [Access checks](#access-checks).                                                                      |
| `imageUrl(id, size, fallback)`, `playlistImageUrl(playlist, size)`                                                 | `images/{id}?size=`. Without ID: `assets/images/default*.svg`. Liked Music always shows `likedMusic.svg`. |
| `audioUrl(id, format)`, `audioDownloadUrl(id)`, `imageDownloadUrl(id, size)`                                       | Stream and download URLs. Downloads use `flac-max` / `original` by default.                               |
| `hdBadge(song)`                                                                                                    | `<i class="bi bi-hd-badge">` for songs with 24 bit or more, tooltip with bit depth and sample rate.       |
| `audioFormat`, `normalization`, `spectrum`, `autoplay`, `coverBackground` and their `set...`                       | Playback preferences in localStorage, see [Settings and events](#settings-and-events).                    |
| `toast(message, type)`                                                                                             | Bootstrap toast at the bottom of the page, created on demand.                                             |
| `escapeHtml`, `formatDuration(ms)`, `pageParam(name)`, `isValidID`, `isPlaylistID`, `loadDescription(id, element)` | Helpers. `formatDuration` gives `m:ss` or `1h 02 min 03 sec`.                                             |

Request details:

- `params` become the query string. Empty values are skipped, arrays are sent as `key[]=a&key[]=b`.
- A plain object body is sent as JSON, a `FormData` as multipart. A `FormData` with a method other than `POST` is
  sent as `POST` with `X-HTTP-Method-Override: <method>` (from when PHP before 8.4 only parsed multipart `POST`
  bodies; the API accepts both).
- Chunked uploads: files over 16 MiB in a `FormData` are uploaded first with `POST uploads` and
  `PUT uploads/{id}?index=N` (3 chunks in parallel, sent with XMLHttpRequest for progress events). Each chunk is tried
  up to 4 times on network errors, 408, 429 and 5xx, with 1, 2 and 4 s pauses. The request then contains
  `<field>Upload=<uploadID>` instead of the file. Uploads are kept per `File` object, so sending the form again after
  an error doesn't upload the file again. On 410 (upload expired) the files are uploaded again once. A failed upload
  is deleted with `DELETE uploads/{id}`. Without a login (sign up picture), the file is sent inside the request.
  `onUploadProgress({loaded, total})` reports the bytes of the chunked uploads.

### Cards

`components/createSongCard.js` (globals, no namespace):

| Function                          | Description                                                                                                                                                                 |
|-----------------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `loadSongs(endpoint, options)`    | `Api.get(endpoint, options.params)`, then `renderSongs()`. Resolves with the songs.                                                                                         |
| `renderSongs(songs, options)`     | Fills `options.containerId` (default `song-list`), calls `initializeSongMenus()`, fires `songsRendered`.                                                                    |
| `createSongCard(song, options)`   | Clones `#song-card-template`. Options: `showIndex`, `showDuration`, `showArtistLinks`, `index`, `containerClass`, `albumView` (track number instead of cover), `queueData`. |
| `toQueueSong(song, album)`        | Converts an API song to the [queue format](#queue). With `album` (`queueAlbum` option) the album is added.                                                                  |
| `normalizeSong(song)`             | Turns `artists` into `{name, id}` objects.                                                                                                                                  |
| `renderArtists`, `formatDuration` | Helpers.                                                                                                                                                                    |

Every card's `.card-body` gets `data-song-id` and `data-song-queue` (JSON of the whole list in queue format). A click
anywhere on the card is handled by the player (see [Starting playback](#starting-playback)). The title, artist
links, like button and menu stop the click from reaching it.

`components/createCollectionCards.js` defines `renderCollectionCards(type, items, options)`,
`loadCollectionCards(type, endpoint, options)` and `playCollectionSongs(songs, source)`. `type` is `album`,
`playlist` or `artist`. Options: `containerId`, `containerClass`, `emptyMessage`, `compact` (song card sized),
`large` (big cover with a play button on hover), `showCreator` (playlists). Album cards are a `div` with
`role="link"` because they contain artist links. The play button of large cards loads `albums/{id}/songs` or
`playlists/{id}/songs` and starts the queue (albums with their `albumID` and cover).

### Other components

| File                           | Global                                                                                              | Description                                                                                                                                                                                                                                                                                           |
|--------------------------------|-----------------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `addMenuContent.js`            | `initializeSongMenus(root)`                                                                         | Three-dot menu of song cards and of the player. Start radio, Not interested, Don't recommend this artist (only with recommendations on), download audio, download image (3 sizes), Add to Playlist (modal, `users/{id}/playlists`, `POST playlists/{id}/songs`), View Album. Runs on `songsRendered`. |
| `components/likes.js`          | `Likes.bind(button, songID)`, `Likes.toggle`, `Likes.load`                                          | Heart toggles for Liked Music. Loads `playlists/LM` once, likes with `POST playlists/LM/songs`, unlikes with `DELETE playlists/LM/songs/{id}`. All buttons of a song stay in sync. Fires `likesChanged`.                                                                                              |
| `components/marquee.js`        | `marquee(element)`                                                                                  | Clips single-line text with a fade, scrolls it on hover when it overflows. Uses a `ResizeObserver`.                                                                                                                                                                                                   |
| `components/expandableList.js` | `ExpandableList.limit(container, {rows, loadMore})`                                                 | Shows the first rows of a card grid with a "Show more" button. Items per row are measured. `loadMore` adds a "Load more" step for paged lists. Re-applies when the grid changes.                                                                                                                      |
| `components/topBar.js`         |                                                                                                     | Syncs `#audioFormatSelector` with `Api.audioFormat()`, builds the account dropdown (profile, history, settings, logout).                                                                                                                                                                              |
| `components/formHandler.js`    | ES module: `initForm`, `collectFormData`, `showToast`, `uploadProgressText`                         | `initForm({selector, endpoint, spinnerSelector, prepareData, request, resetOnSuccess, onSuccess, onError})` sends a form with `Api.post` (or `request`). Skips empty files and empty `name[]` entries. Needs `#toast-container`.                                                                      |
| `components/dynamicFields.js`  | ES module: `initDynamicFields`                                                                      | Rows that are added by cloning the first row and removed with a button, with a minimum row count.                                                                                                                                                                                                     |
| `components/dynamicSelect.js`  | ES module: `populateSelect`                                                                         | Fills `<select>`s from a list endpoint with `valueKey` and `textFormatter`.                                                                                                                                                                                                                           |
| `components/duplicateCheck.js` | `DuplicateCheck.post(path, formData, options)`                                                      | Song upload with `checkDuplicates=true`. On a 409 with `duplicates`, a Bootstrap modal compares the qualities and offers "Replace its audio" (`replaceSongID`), "Upload as a new song" or cancel (resolves `null`). Warns about padded bit depth and upsampled files.                                 |
| `components/adminList.js`      | `AdminList.create(config)`, `actionButtons`, `descriptionCell`                                      | Admin table: search form, infinite scroll (`limit` 20), delete with confirmation, edit via `config.edit`, descriptions loaded on click.                                                                                                                                                               |
| `components/adminEditor.js`    | `AdminEditor.open({title, endpoint, load, fields})`, `pickers`, `toItem`, `artistItems`, `loadText` | Edit dialog in a native `<dialog>`. Field types `text`, `email`, `password`, `date`, `textarea`, `checkbox`, `image`, `file`, `entities` (search picker, ordered). Sends only changed fields with `PATCH`, resolves with the reloaded record.                                                         |
| `discover/discover.js`         | `initDiscoverSongList`, `initDiscoverCollectionList`                                                | Infinite scroll with an `IntersectionObserver`, 48 items per page. The sort (`title:asc`, ...) is kept in `?sortBy=&sortOrder=`. `forYou` sends a random `seed` per visit and is removed without recommendations. All loaded songs form the queue.                                                    |
| `create/releaseForm.js`        | `ReleaseForm.initArtistFields`, `canCreateReleases`                                                 | Artist selects of `create/song.php` and `create/album.php`. For non-admins the own artist is the disabled first select, others are collaborators.                                                                                                                                                     |

### `account/settings.js`

Each `<section data-section="...">` is shown for its URL hash and initialized when first shown.

| Section            | Description                                                                                                                                                                                                                          |
|--------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `#account`         | Username, email, password, picture. `PATCH auth/me`.                                                                                                                                                                                 |
| `#playback`        | Streaming quality, normalization, spectrum, autoplay, cover background. Same localStorage values as the top bar and the player buttons.                                                                                              |
| `#recommendations` | Switches `recommendationsEnabled` and `historyPaused` (`PATCH auth/me`), history summary, forget skips (`DELETE history/skips`), not interested list (`recommendations/not-interested`), analyzer status (`recommendations/status`). |
| `#scrobbling`      | ListenBrainz (token, optional API URL) and Last.fm (`integrations/lastfm/authorize`, returns with `?token=&lastfmState=`). `integrations`.                                                                                           |
| `#api-keys`        | List, reveal, copy and delete keys, create keys with expiry date or without, admins with `adminAccess`. `api-keys`.                                                                                                                  |

### `account/history.js`

The plays grouped by day, 100 per page with "Load more". Deletes single plays, a selection, a date range or
everything with `DELETE history` (`playIDs`, `from`/`to`, `all`), and pauses the history. Admins open another user's
history with `?userID=`, then `userID` is sent with every request.

## The player

`components/player.php` holds the markup, `components/player.js` the `MusicPlayer` class (`window.player`).
It uses `AudioEngine` (`components/audioEngine.js`), `WaveformSeekbar` (`components/waveformSeekbar.js`) and
`Spectrum` (`components/spectrum.js`). The bar stays hidden (`d-none`) until there is a queue. It plays through one
`<audio>` element: there is no gapless playback, no crossfade and no preloading of the next song's audio. Lyrics are
not shown anywhere in the frontend.

### Queue

`player.queue` is an array of queue songs, `player.currentIndex` the playing one:

| Field                                   | Description                                                                         |
|-----------------------------------------|-------------------------------------------------------------------------------------|
| `songID`, `title`, `audioID`, `imageID` |                                                                                     |
| `artists`, `artistIDs`                  | Names joined with `", "`, IDs in the same order                                     |
| `songLength`, `bitDepth`, `sampleRate`  | Length in ms, quality for the HD badge                                              |
| `albumID`, `albumTitle`, `albumImageID` | Only when queued from an album. The album cover is shown instead of the song image. |
| `autoplay`                              | `true` for songs added by autoplay                                                  |

Entries without a valid `songID` or without an `audioID` key are dropped (`normalizeQueueSong()`). `queueSource`
(`{type, title}`, e.g. a mix or a radio) is shown as the title of the queue panel, `null` shows "Queue".

The queue panel lists all entries. Clicking one plays it, the x removes it, "Clear" keeps only the current song. The
kill button stops playback, empties the queue and deletes the saved state.

### Starting playback

- Song cards: a click on `.card-body[data-song-id]` is caught on `document`. The card's `data-song-queue` becomes the
  queue, starting at the clicked song (`loadQueueFromData()`). Without it, the song is fetched and played alone
  (`loadSingleSong()`, `GET songs/{id}`).
- `player.loadQueueFromData(songs, songID, source)` with API or queue songs, used by `playCollectionSongs()` and the
  mix cards.
- `player.startRadio(songID)`: `GET songs/{id}` and `GET recommendations/radio?songIDs=<id>&limit=25`, the queue
  source is "Radio: <title>". Started from the song menu.

With shuffle on, a new queue is shuffled with the clicked song first.

Next plays the following entry. At the end it wraps to the first one if repeat is on, otherwise autoplay is tried and
then "End of queue" is shown. Previous restarts the song after 3 s, otherwise goes back (to the last entry with
repeat). Removing the playing entry plays the one that takes its place.

### Shuffle and repeat

Both are saved per browser (`shuffleMode`, `repeatMode`) and survive new queues.

- Shuffle cycles off, on, smart. Turning it on keeps the original order in `originalQueue` and shuffles everything
  after the current song (Fisher-Yates). Smart shuffle spreads the songs of each first artist evenly over the queue and
  then swaps neighbours of the same artist apart. Switching between the two reshuffles the upcoming songs, turning it
  off restores the original order.
- Repeat cycles off, queue, one. Repeat one replays the song when it ends (and counts another play), but Next still
  moves on.

### Autoplay

When the queue is about to end (`currentIndex >= queue.length - 2` on every song start, or Next at the end),
`extendQueue()` appends similar songs from `GET recommendations/radio` with `songIDs` (the last 5 queue songs),
`exclude` (up to 300 queue song IDs) and `limit=20`. Only if autoplay is on in this browser (`playerAutoplay`, default
on), the user's recommendations are on (`Api.me().recommendationsEnabled`) and repeat is off. Added entries have
`autoplay: true` and appear under "Autoplay: similar songs" in the queue panel.

### Listens and plays

Plays follow the ListenBrainz/Last.fm rule, the server checks it again (see [DOCUMENTATION.md](DOCUMENTATION.md)):

1. When a song actually starts (`playing` event), `POST songs/{id}/listen` with `albumID` if it was queued from an
   album. The response's `listenID` is kept. Late responses for an earlier song are ignored.
2. Every `timeupdate` adds the position change to the listened time, but only steps between 0 and 2 s while playing,
   so seeking doesn't count.
3. At half of the song or 240 s, whichever is less, `POST songs/{id}/play` with the `listenID`. Once per song start.

Continuing a song after a page load is not a new listen, but the saved progress (`playProgress`) still counts toward
the threshold.

### Persistence

There is no single-page navigation, every link loads a new page. The player saves its state in localStorage and
restores it when the next page with a player loads: the queue (with the order from before shuffling and the queue
source), the current song, the position and whether it was playing. The song is loaded again, seeks to the saved
position on `loadedmetadata` and plays only if it was playing. A rejected `play()` (e.g. blocked by the browser's
autoplay policy) is ignored, the player then stays paused.

The queue is saved on every change, every 20 s while playing and on `beforeunload`. The position is saved every
250 ms. Tabs don't sync, the last one to write wins.

### Quality and loading

The stream URL is `audio/{audioID}?format=<format>` with the format from the top bar or the settings:

| Value         | Label    | Description                      |
|---------------|----------|----------------------------------|
| `flac-max`    | Original | Lossless, up to 24 bit / 192 kHz |
| `flac-normal` | Lossless | 16 bit / 44.1 kHz, the default   |
| `opus-high`   | High     | Opus 128 kbps                    |
| `opus-medium` | Medium   | Opus 80 kbps                     |
| `opus-low`    | Low      | Opus 32 kbps                     |

The values match `AudioFormat` in `objects/Audio.php`. Saved values from before the qualities existed are mapped (`flac`
to `flac-max`, `opus` to `opus-high`). Changing the format reloads the current song at the same position.

While loading, the play button shows a spinner and play/pause is disabled. On an `error` event the song is loaded
again up to 3 times, 2 s apart, with a cache-busting `&r=<timestamp>` parameter.

### Audio engine and normalization

`AudioEngine` handles volume, mute and normalization. The player never sets the `<audio>` volume directly.

The Web Audio graph is `<audio>` -> normalization gain -> volume gain -> speakers, with an analyser tapped after the
normalization gain. It is only built while normalization or the spectrum is on, and only once the browser allows
audio (after a click or key press). Until then, and without Web Audio, the element's own volume is used and songs can
only be turned down. Once routed, the element stays in the graph. Gain changes ramp with a 50 ms time constant.

Normalization uses the loudness (EBU R128) and sample peak from `GET audio/{id}/analysis`:

| Level    | Target   | Peak ceiling |
|----------|----------|--------------|
| `off`    |          |              |
| `loud`   | -11 LUFS | 0 dBFS       |
| `medium` | -14 LUFS | -1 dBFS      |
| `quiet`  | -19 LUFS | -1 dBFS      |

A song is only turned up until its peak reaches the ceiling (no limiter). The gain is limited to +12 / -24 dB. While
the next song's loudness is unknown, the previous gain is kept. Without analysis the song plays unchanged. The analysis
is cached per page load (200 entries) and the next song's analysis is preloaded.

The volume slider (0-100) is saved as `volume` (0-1). Mute is not saved.

### Waveform seek bar and spectrum

`WaveformSeekbar` draws the `waveform` (values 0-100) of the analysis as bars on a canvas, with flat bars while it is
unknown and a 350 ms transition. Click or drag to seek, the song jumps when the button is released, Escape cancels.
A tooltip shows the time under the pointer. It is a focusable ARIA slider: arrow keys +-5 s, Page Up/Down +-30 s,
Home/End.

`Spectrum` draws bars on a log scale (50 Hz - 26 kHz) on the canvas behind the player bar. It runs its own FFTs on
the analyser's samples, with the shortest window (512-4096 samples) that resolves each bar, and compensates the output
latency. It draws at most 60 fps, 30 fps on slow devices, and only while playing in a visible tab. It is on by
default unless the user prefers reduced motion.

### Other player features

- Cover background: the large cover is set as `--player-bg` on `<body>` with the class `player-bg` and shown blurred
  behind the page. The image button toggles `player-bg-off`.
- Media Session: title, artists, album (`albumTitle` or `GET songs/{id}/album`) and the large cover. Handlers for
  play, pause, previous and next track, no seeking.
- Title: while a song is loaded, `document.title` is `<title> • <artists> - BeatStream`. Pages call
  `setPageTitle(title)` (defined in `player.js`) instead of setting `document.title`.
- Playing cards get the class `playing` (`updateCurrentlyPlaying()`), again after every `songsRendered`.
- The like button next to the song info is bound with `Likes.bind()`. The three-dot menu next to the queue button
  comes from `addMenuContent.js`.

Keyboard shortcuts on the whole page, without modifier keys and not in `<input>` or `<textarea>`:

| Key      | Action     |
|----------|------------|
| Space, K | Play/pause |
| N        | Next       |
| P        | Previous   |

### Settings and events

localStorage keys:

| Key                     | Value                                               | Set by                  |
|-------------------------|-----------------------------------------------------|-------------------------|
| `audioFormat`           | Streaming format                                    | Top bar, settings       |
| `playerNormalization`   | `off`, `loud`, `medium`, `quiet`                    | Settings                |
| `playerSpectrum`        | `on`, `off` (unset: off with reduced motion)        | Player button, settings |
| `playerAutoplay`        | `on`, `off` (unset: on)                             | Settings                |
| `playerCoverBackground` | `on`, `off` (unset: on)                             | Player button, settings |
| `shuffleMode`           | `off`, `on`, `smart`                                | Player                  |
| `repeatMode`            | `off`, `queue`, `one`                               | Player                  |
| `volume`                | JSON number 0-1                                     | Player                  |
| `queueState`            | JSON `{queue, currentIndex, originalOrder, source}` | Player                  |
| `currentTime`           | JSON number, seconds                                | Player                  |
| `isPaused`              | JSON boolean                                        | Player                  |
| `playProgress`          | JSON `{songID, pending, listened, listenID}`        | Player                  |

Custom events on `document`:

| Event                    | Detail            | Fired by                                | Handled by                                       |
|--------------------------|-------------------|-----------------------------------------|--------------------------------------------------|
| `audioFormatChanged`     | `{format}`        | `Api.setAudioFormat()`                  | Player (reloads the song), `topBar.js`, settings |
| `normalizationChanged`   | `{level}`         | `Api.setNormalization()`                | Player, settings                                 |
| `spectrumChanged`        | `{enabled}`       | `Api.setSpectrum()`                     | Player, settings                                 |
| `autoplayChanged`        | `{enabled}`       | `Api.setAutoplay()`                     | Player, settings                                 |
| `coverBackgroundChanged` | `{enabled}`       | `Api.setCoverBackground()`              | Player, settings                                 |
| `likesChanged`           | `{songID, liked}` | `likes.js`                              | `view/playlist.php`                              |
| `songsRendered`          |                   | `renderSongs()` (bubbles from the list) | Player (highlight), `addMenuContent.js` (menus)  |
| `songNotInterested`      | `{songId}`        | Song menu                               | `index.php`, `discover.js` (remove the card)     |
| `songPlaying`            | `{songId}`        | Player                                  | Nothing                                          |

`api.js` turns `storage` events of the five preference keys into the matching events, so changes in another tab
apply right away.

## Styling

Every page sets `<html data-bs-theme="dark">`, there is only a dark theme.

- `mainStyle.css` is loaded in every page's `<head>`. It imports `assets/fonts/inter/inter.css` and defines the
  design tokens in `:root` (`--color-*`, `--radius*`, `--shadow-*`, `--transition-*`, `--sidebar-width`,
  `--navbar-height`, `--marquee-*`), then maps them onto Bootstrap's variables (`--bs-body-bg`, ...). The rest is split
  into commented sections: base and layout, top bar, sidebar, tabs, admin, admin edit dialog, forms, cards, song cards,
  song menu, like button, add to playlist dialog, marquee, collection cards, artist and label pages, search, show
  more, edit playlist, mixes, play button.
- `playerStyle.css` is loaded by `components/player.php`: cover background, cover panel, player bar, queue panel,
  responsive rules. Its variables: `--spectrum-bar-bottom`, `--spectrum-bar-top`, `--spectrum-peak`,
  `--waveform-played-start`, `--waveform-played-end`, `--waveform-unplayed`, `--waveform-preview`, `--toggle-on`.
  The canvases read their colors from them.
- Fonts: Inter variable font (weights 100-900), one `woff2` per subset, loaded only when the page contains characters
  of the subset (`unicode-range`).
- Icons: `assets/icons/icons.css` is a local subset of Bootstrap Icons, used like the original
  (`<i class="bi bi-play-fill"></i>`). `.bi` draws `currentColor` through a CSS mask, each `.bi-<name>` sets
  `--bi-icon: url("<name>.svg")`. Icons scale with the font size. The Bootstrap Icons CDN is not loaded, so only the
  listed icons exist. To add one, put its SVG in `assets/icons/` and add a `.bi-<name>` rule.
- `assets/images/`: the logos, `likedMusic.svg` and the default images used by `Api.imageUrl()` (`defaultSong.svg`,
  `defaultAlbum.svg` (also for labels), `defaultPlaylist.svg`, `defaultArtist.svg`, `defaultUser.svg`).

## Conventions

### Adding a page

1. Create `<folder>/<name>.php` with the [page structure](#page-structure). Don't use the folders nginx blocks (`data`,
   `docker`, `database`, `tools`, `controller`, `objects`, `docs`, ..., see `docker/nginx/prod.conf`).
2. Include `topBar.php` first in `<body>`, then `sidebar.php` with `activePage`.
3. Pages that play music: Bootstrap bundle, `player.php`, `addMenuContent.js` (song and player menus), then the
   templates and card scripts they need.
4. In the inline script, `await Api.requireAccess()` (with `{admin: true}` for admin pages) before loading data.
   Keep content hidden until it is rendered, read parameters with `Api.pageParam()` and check IDs with
   `Api.isValidID()`. Use `setPageTitle()` on pages with the player.
5. Link it from `$links` in `components/sidebar.php`, the dropdown in `components/topBar.js` or `$adminTabs` in
   `components/adminTabBar.php` (admin pages must be named `admin/view/{key}s.php` and `admin/add/{key}.php`).

### Adding a component

- Scripts: a classic script with an IIFE that puts one object on `window` (like `api.js`, `likes.js`,
  `expandableList.js`), or an ES module with exports for `<script type="module">` pages. Start the file with a comment
  that shows the usage.
- Markup that is reused: a PHP or HTML file in `components/`, included with `includeComponent()`. Variables are
  passed in the array.
- Build elements with `textContent`. Where HTML strings are needed, escape values with `Api.escapeHtml()`.
- Let components talk through custom events on `document` instead of calling each other.
- Styles go in a commented section of `mainStyle.css` (or `playerStyle.css` for the player) and use the design tokens.

### Calling the API

- Always use `Api`, never `fetch()` directly. It adds the base URL, the method override and chunked uploads, and
  throws `ApiError`.
- Pass query parameters as an object, send JSON objects for simple writes and `FormData` when files are involved.
  Remove empty file inputs before sending (`collectFormData()` does this).
- On `error.status === 401`, redirect to `Api.loginUrl()`. Show other errors with `error.message` in an alert box,
  `Api.toast()` or `showToast()`.
- Show upload progress with `onUploadProgress` (e.g. `uploadProgressText()`).
