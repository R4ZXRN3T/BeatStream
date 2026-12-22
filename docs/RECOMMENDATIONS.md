# Recommendations internals

How plays, the listening history and the recommendations work inside BeatStream. For the endpoints see
[Plays](DOCUMENTATION.md#plays), [Recommendations](DOCUMENTATION.md#recommendations) and
[History](DOCUMENTATION.md#history). For running the analyzer service see
[`docker/analyzer/README.md`](../docker/analyzer/README.md).

The main pieces:

| Part            | File                                           | Does                                                                        |
|-----------------|------------------------------------------------|-----------------------------------------------------------------------------|
| Analyzer        | `docker/analyzer/`                             | Embeddings, style probabilities, style clusters, fingerprints               |
| Plays           | `controller/PlayController.php`                | Listens, plays, skips                                                       |
| History         | `controller/HistoryController.php`             | Listing and deleting plays/skips, "not interested"                          |
| Recommendations | `controller/RecommendationController.php`      | Taste, quick picks, mixes, radio, `sortBy=forYou`                           |
| Duplicates      | `controller/AudioController.php`               | Chromaprint comparison on upload                                            |
| Schema          | `database/migrations/0004_recommendations.sql` | `audio_embedding`, `style_cluster`, `skips`, `not_interested`, `user_taste` |

Everything in PHP is computed at request time. The only cache is `user_taste`.

## Data flow

```mermaid
flowchart LR
    upload["Upload / replace audio"] -->|"fpcalc"| fp["audio.fingerprint"]
    upload -->|"pg_notify('beatstream_analyzer')"| watcher["watcher.py"]
    watcher -->|"subprocess"| analyze["analyze.py"]
    analyze --> fp
    analyze --> emb["audio_embedding: embedding, styles"]
    analyze --> clusters["style_cluster + audio_embedding.clusterID"]
    analyze -->|"tasteUpdatedAt = NULL"| users["users"]

    player["Web player"] -->|"POST songs/{id}/listen"| listen["listen"]
    listen -->|"POST songs/{id}/play"| plays["plays"]
    listen -->|"replaced too early"| skips["skips"]

    plays --> taste["taste(): user_taste"]
    skips --> taste
    likes["Liked Music, own playlists"] --> taste
    ni["not_interested"] --> taste
    emb --> taste
    taste --> pool["pool()"]
    clusters --> pool
    plays --> pool
    pool --> qp["Quick picks"]
    pool --> mixes["Mixes"]
    pool --> radio["Radio / autoplay"]
    pool --> foryou["sortBy=forYou"]
```

## Analyzer

### Process model

The container runs `watcher.py`. It holds one database connection, runs `LISTEN beatstream_analyzer` and checks
`common.has_work()`: audio referenced by a song without an embedding of the current model, audio without fingerprint, or
no style clusters while at least 2 embeddings exist. Failed analyses don't count as work.

If there is work, it starts `analyze.py` as a subprocess and waits for it. Notifications that arrived meanwhile are
drained, then it checks again. Without work it waits for a notification, at most `ANALYZER_POLL_SECONDS` (default 3600,
minimum 10). A non-zero exit of `analyze.py` is followed by a 60 s sleep. Database errors (not reachable, migrations not
applied yet) are retried after `min(300, 5 * failures)` seconds.

PHP sends `SELECT pg_notify('beatstream_analyzer', '')` in `AudioController::notifyAnalyzer()`, called by
`SongController` after creating a song with audio and in `replaceAudio()`. Inside a transaction PostgreSQL delivers it
on
commit. Without a running analyzer the notification is lost, the hourly poll picks the work up later.

`analyze.py` runs everything pending and exits, so the model memory (about 350 MB) is returned to the system. The
watcher itself stays at about 20 MB. `analyze.py` lowers its priority with `os.nice(10)` and takes the session advisory
lock `4242017032` (`pg_try_advisory_lock`). If another run holds it, it exits with code 0. Order of work:

1. Fingerprints of audio with `fingerprint IS NULL` (see [Duplicate detection](#duplicate-detection)).
2. Embeddings, one audio at a time (`next_pending()`): never analyzed audio first, then audio of another model, by
   `audioID`. Each audio is queried separately, so uploads during a run are picked up by the same run.
3. If at least one song was analyzed, or no clusters exist: rebuild the style clusters.
4. If at least one song was analyzed: `UPDATE users SET tasteUpdatedAt = NULL`, so every user's taste is recomputed.

Options: `--retry-failed` (also audio with `error IS NOT NULL`), `--all` (sets every `model` to `'reanalyze'`),
`--recluster` (only step 3).

### Model and preprocessing

Model: Discogs-EffNet, `discogs-effnet-bsdynamic-1.onnx`, run with ONNX Runtime on the CPU. Essentia only loads the
audio and computes the model input (`TensorflowInputMusiCNN`, a 96-band mel spectrogram). The model name is stored in
`audio_embedding.model`; audio analyzed with another model is analyzed again.

| Step        | Value                                                                                            |
|-------------|--------------------------------------------------------------------------------------------------|
| Source file | Best existing format: FLAC Max, FLAC Normal, Opus, Opus Medium, Opus Low (`common.audio_path()`) |
| Decoding    | `MonoLoader`, mono, 16 kHz, `resampleQuality=4`                                                  |
| Length      | Cut at 20 minutes. Shorter than 1 s is an error. Shorter than one patch is padded with silence   |
| Frames      | 512 samples, hop 256 (16 ms)                                                                     |
| Patches     | 128 frames (about 2 s), hop 62 frames (about 1 s)                                                |
| Batches     | 16 patches per ONNX run                                                                          |
| Outputs     | `embeddings` (1280 per patch), `activations` (400 style probabilities per patch)                 |

The song embedding is the mean of all patch embeddings, normalized to length 1. A zero or non-finite norm is an error (
"silence?"). The style vector is the mean of the patch activations. Both are stored as `halfvec` (16-bit floats):
`embedding HALFVEC(1280)`, `styles HALFVEC(400)`. Style names come from the model's `.json`, with the genre prefix
removed (`Electronic---Deep House` becomes `Deep House`).

ONNX Runtime uses `ANALYZER_THREADS` intra-op threads (default 4), 1 inter-op thread, and the CPU memory arena is off
so the memory of the largest batch is not kept. Batch size 16 needs about 350 MB, 64 about 500 MB and is not faster.

### Failures

Any exception during one audio (missing file, decoder error, too short, unusable embedding) stores a row with
`embedding` and `styles` NULL and `error` set (first 1000 characters). It is not retried automatically: neither
`has_work()` nor `next_pending()` select it without `--retry-failed`. Audio handled in a run is remembered in `done`, so
a failing file is not picked again in the same run. The model is loaded on the first audio that needs it, so runs that
only do fingerprints or clusters never load it.

### Style clusters

`recluster()` runs spherical k-means (cosine similarity) over the embeddings of all songs with audio.

- Fewer than 2 embeddings: `style_cluster` is emptied.
- `k = max(1, min(24, round(sqrt(n / 4)), n))`. Examples: 100 songs give 5 clusters, 1,000 songs 16, the 24 cap is
  reached at about 2,200 songs.
- Warm start: if the number of existing clusters equals `k`, their centroids (ordered by `clusterID`) are the start
  and k-means runs once. Clusters then only drift when songs are added.
- Cold start: 4 k-means++ initializations with a fixed seed (1), the one with the highest total similarity wins.
- At most 50 iterations, stops when no label changes. An empty cluster takes over the song that fits its own cluster
  worst.
- Name: for each cluster `typical = mean * sqrt(mean / overall)` per style, where `mean` is the cluster's mean style
  probability and `overall` the library's. The name is the two most typical styles, `"A & B"`. If that name is taken,
  the next unused pair of the top 4. If all 6 pairs are taken: `"A <number>"`.
- `style_cluster.styles` stores the 5 most probable styles of the cluster as JSON.

The rebuild is one transaction: delete all clusters, insert the new ones, reset and set `audio_embedding.clusterID`.
Cluster IDs are the k-means indices `0..k-1` and are reused by the next rebuild. The mix key therefore also contains a
hash of the cluster name (`style-<clusterID>-<crc32 of name>`, `styleMixKey()`), so a key of an older home page returns
404 instead of the songs of another sound.

## Plays, listens and skips

The client-facing flow is in [Plays](DOCUMENTATION.md#plays). Internals:

- `POST songs/{id}/listen` (`PlayController::startListen()`): in one transaction, records a possible skip of the
  previous listen, deletes the user's open listen and inserts a new `listen` row (`listenID`, `userID`, `songID`,
  `albumID`, `startedAt`). The album is the given one if it contains the song, else the song's earliest album.
- Required time: `min(floor(length_s * 0.5), 240)` seconds, 240 if the length is unknown.
- `POST songs/{id}/play` (`completeListen()`): needs a listen with this `listenID`, user and song. The server only
  checks
  wall-clock time: `now - startedAt + 3 >= required`. The listen row is deleted (a parallel request that deletes 0 rows
  gets 409), the play is inserted into `plays` (`songID`, `albumID`, `userID`, `playedDate`) and queued for scrobbling.
- The web player (`components/player.js`) starts the listen on the first `playing` event and counts real playback:
  `timeupdate` deltas between 0 and 2 s. Seeks, pauses and the time before the listen was started don't count. The
  progress and `listenID` are kept in local storage across page loads. The threshold is the same rule
  (`playCountRatio = 0.5`, `playCountMaxSeconds = 240`).
- Open listens older than 2 days are deleted by `cleanupJob.php`.

**Skips.** `recordSkip()` runs when a new listen starts. The previous listen counts as a skip if it is of another song,
the user's history is not paused, and less than the required time has passed since it started. A listen open for longer
was probably paused, not skipped. A completed listen is already deleted, so a finished song is never a skip. Restarting
the same song is not a skip. Stored: `userID`, `songID`, `listenedSeconds` (wall-clock seconds since the listen
started, pauses included) and `skippedAt`.

**History pause.** With `users.historyPaused = TRUE`, `recordPlay()` stores the play with `userID = NULL`. It still
counts
for song and album play counts and is scrobbled, but is not in the history and not used for recommendations. No skips
are
stored.

**Deleting history** (`HistoryController`) really deletes rows from `plays` (and `skips` for ranges and `all`), removes
pending `scrobble_queue` entries of those plays, and sets `tasteUpdatedAt = NULL`. The same reset happens when skips are
forgotten and when "not interested" entries are added or removed.

## Taste model

`RecommendationController::taste()` computes one score per song for a user, 0..1, and stores it in `user_taste`.

### Signals

`seeds()` sums the weights of every signal per song. Ages are in days.

| Signal                                          | Weight per entry                                                      |
|-------------------------------------------------|-----------------------------------------------------------------------|
| Play                                            | `exp(-age / 30) + 0.25 * exp(-age / 365)`                             |
| Song in Liked Music (`playlist.kind = 'likes'`) | `3.0 * (0.5 + 0.5 * exp(-age / 180))`, age from `in_playlist.addDate` |
| Song in another playlist the user created       | `1.0 * (0.5 + 0.5 * exp(-age / 180))`                                 |
| Skip                                            | `-0.6 * exp(-age / 30)`                                               |
| Song marked "not interested"                    | `-5.0`                                                                |

Artists marked "not interested" are not seeds, they are only excluded (see [Song pool](#song-pool)).

Per song: a sum above 0.01 becomes a positive seed with weight `log(1 + sum)`, so heavy rotation doesn't drown out the
rest. A sum below -0.01 becomes a negative seed with the raw sum. The 60 strongest positive and 30 strongest negative
seeds are kept.

### Score

One SQL query computes, for every analyzed song, a kernel density over the seeds' embeddings with cosine distance `d`:

```
positive = Σ max(w, 0)  * exp(-d / 0.1)     over the seeds
negative = Σ max(-w, 0) * exp(-d / 0.1)
```

A song at distance 0.1 from a seed gets 1/e of its weight. The artist weight of a song is the sum of seed weights of all
seeds credited to that artist (any artist index), and per song the maximum over its artists. All three are divided by
their maximum over the library (the artist weight by its maximum absolute value).

| Song                                       | Score (clamped to 0..1, rounded to 4 places)                                           |
|--------------------------------------------|----------------------------------------------------------------------------------------|
| Analyzed, and a positive seed is analyzed  | `0.8 * sqrt(positive) + 0.2 * max(artist, 0) - 0.4 * negative - 0.2 * max(-artist, 0)` |
| Not analyzed, or no positive seed analyzed | `0.15 + 0.6 * max(artist, 0) - 0.15 * max(-artist, 0)`                                 |

The square root gives niches the user rarely plays a fair share. Without any seed nothing is stored and every song gets
`NEUTRAL_TASTE = 0.25`. There are no per-user taste vectors or centroids; the taste is this per-song table.

### Caching

`user_taste` is deleted and refilled for the user in one transaction, which also sets `users.tasteUpdatedAt`. It holds
one row per song in the library. A per-user advisory lock (`pg_advisory_xact_lock(hashtext('beatstream-taste:<id>'))`)
makes parallel requests wait for the first computation instead of repeating it. Every recommendation entry point calls
`taste()` first. The taste is recomputed when:

| Condition                                                                         | Recompute |
|-----------------------------------------------------------------------------------|-----------|
| `tasteUpdatedAt` is NULL (history change, "not interested", analyzer run)         | Yes       |
| Older than 86400 s                                                                | Yes       |
| Younger than 600 s                                                                | No        |
| Otherwise: a play, skip or playlist addition of the user newer than the timestamp | Yes       |

Removing songs from Liked Music or playlists is not detected by the last check and only takes effect after 24 h.

## Song pool

`pool()` loads every song with audio that is not "not interested" (directly, or through any credited artist), with:

| Field        | Meaning                                          |
|--------------|--------------------------------------------------|
| `taste`      | `user_taste.score`, at least 0.01. Missing: 0.25 |
| `playCount`  | The user's plays of the song                     |
| `lastPlayed` | The user's last play                             |
| `recent`     | `Σ exp(-age_days / 7)` over the user's plays     |
| `month`      | `Σ exp(-age_days / 30)`                          |
| `artistID`   | Main artist (lowest `artistIndex`)               |
| `clusterID`  | Style cluster, NULL if not analyzed              |

**Freshness** (`freshness()`): how much the user would like to hear a song again. 1 for never played songs, else
`max(0.02, 1 - exp(-days / (30 * (1 + ln(1 + playCount)))))`. One play recovers over about 51 days (time constant), ten
plays over about 102.

**Ranking** (`rank()`): Gumbel-max sampling on the log score:
`key = ln(score) + T * -ln(-ln(u))` with `u = (crc32("<seed>:<id>") + 0.5) / 2^32`. The order is random, but the same
for the same seed. `T = 0.3` by default; the top item is drawn roughly proportional to `score^(1/T)`. With groups
(artists), each later item of the same group gets `ln(0.8)` added per earlier one, then the list is sorted again.

**Picking** (`pick()`): takes the first `count` ranked songs with at most `perArtist` per main artist. If that leaves
the list short (few artists), the best skipped songs fill it up. Then the list is reordered greedily: the next song is
the first of the next 6 whose artist differs from the previous one (for radio: starting from the last seed's artist).

## Surfaces

### Quick picks

`quickPicks()`, new random seed on every call.

1. Artist interest: per main artist `Σ (recent + 0.3 * month)` over its songs, divided by the maximum (0..1).
2. Played songs (`playCount > 0`):
   `(recent + 0.3 * month + 0.15 * artistInterest + 0.01) * (0.6 + 0.4 * taste) * (1 - 0.8 * exp(-hours / 1.5))`.
   The last factor keeps the song that just played out for a while. Picked: `limit - 2`, at most 6 per artist.
3. Unplayed songs of artists with interest: `taste * artistInterest`, at most 2 per artist, fill up to `limit`.
4. Unplayed songs by `taste` fill the rest (little history), at most 2 per artist.
5. The result is shuffled (`rank()` with equal scores) and spread so no artist comes twice in a row.

`QUICK_PICKS_NEW = 2` reserves room for new songs; with little played history step 3 can fill more than 2. The
per-artist limits apply per step, not across steps. Without any history every song falls into step 4 with taste 0.25,
so the result is random.

### Mixes

`mixes()` lists candidates and keeps those with at least `MIN_MIX_SONGS = 8` scored songs:

| Key                 | Title / subtitle                                  | Score per pool song                                     |
|---------------------|---------------------------------------------------|---------------------------------------------------------|
| `supermix`          | My Supermix / "Everything you like, old and new"  | `taste * (0.4 + 0.6 * freshness)`                       |
| `discover`          | Discover Mix / "Songs you haven't heard yet"      | `taste`, only unplayed songs                            |
| `replay`            | Replay Mix / "Your most played songs"             | `playCount + 3 * recent`, only played songs             |
| `style-<id>-<hash>` | `<cluster name> Mix` / "N songs that sound alike" | `taste * (0.5 + 0.5 * freshness)`, only cluster members |

Style candidates: clusters with `size >= 8`, sorted by the user's affinity
`Σ (recent + 0.1 * playCount + 0.01 * taste)` over the cluster's pool songs, top 6. Without history the affinity only
grows with the number of songs, so the biggest clusters come first. `N` is the number of the cluster's songs in the
user's pool.

Images: the 40 best scored songs (no randomness) are hydrated, and up to 4 different covers are taken, first ones that
the mixes listed before don't show, then any.

`mix()` ranks the scores with a random seed (`T = 0.3`), picks `MIX_SIZE = 40` songs with at most 3 per artist, then
`flowOrder()`: starting from the first song, the next one is chosen randomly among the 3 closest remaining songs (cosine
distance). Songs without embedding go to the end in their ranked order. An unknown key, or a style key whose cluster no
longer exists or has another name, returns null (404).

### Radio and autoplay

`radio()` with seeds (oldest first) and exclusions. The endpoint keeps the last 10 seeds and the last 500 exclusions.
Seeds are always excluded.

1. Target: the mean of the seed embeddings weighted `1, 2, ..., n` (the last seed counts most), normalized.
2. Candidates: the `300 + count(exclude)` nearest songs to the target (`ORDER BY embedding <=> target`), minus excluded
   and non-pool songs. Score:
   `similarity^8 * (0.5 + 0.5 * taste) * (1 - 0.9 * exp(-hours_since_last_play / 6))`.
3. If that gives fewer than `limit` songs (seeds not analyzed, small library): every other pool song is added with
   `0.001 * taste * (10 if same artist as a seed, else 1) * freshness`.
4. `rank()` with `T = 0.4` and artist groups, then `pick()` with at most 5 per artist, starting from the last seed's
   artist.

The web player uses it in two places. Autoplay (`extendQueue()`): when the current index reaches the second to last
song, or the queue ended before songs arrived, it requests 20 songs with the last 5 queue songs as seeds and up to 300
queue song IDs as exclusions, and marks them `autoplay`. It runs only when autoplay is on in the browser, the user's
recommendations are on and repeat is off. "Start radio" (`startRadio()`) requests 25 songs for one seed and replaces the
queue.

### `sortBy=forYou`

`Api::forYou()` passes `userID`, `seed`, `limit` and `offset` to the `forYou*()` methods. The seed defaults to the
current date (`Y-m-d`), at most 64 characters. `discover/discover.js` and `index.php` send a random seed per page load,
so the order changes per visit but stays the same while paging.

| List      | Score                                                                                | Artist spreading  |
|-----------|--------------------------------------------------------------------------------------|-------------------|
| Songs     | `taste * freshness`                                                                  | Main artist       |
| Albums    | Group score of `in_album` songs                                                      | Main album artist |
| Artists   | Group score of all songs the artist is credited on; "not interested" artists removed | None              |
| Playlists | Group score of playlists the user can see (public or own), without Liked Music       | None              |

Group score (`rankGroups()`): `0.6 * mean(top 3 song tastes) + 0.4 * mean(all song tastes)`, times
`freshness(ceil(group plays / group songs), last play of any song)`. Only pool songs count. Groups without pool songs
are left out of the result entirely. `includeSingles=false` (home page) filters `album.isSingle = FALSE`.

Every page request recomputes the pool and the whole ranking, then slices `offset`/`limit`. Pages fit together as long
as the taste and plays don't change in between; a taste recompute (new plays after 10 minutes) can move items between
pages.

### Fallbacks

| Situation                        | Behaviour                                                                                                                   |
|----------------------------------|-----------------------------------------------------------------------------------------------------------------------------|
| No embeddings (analyzer missing) | Taste from artists only (second score row). No style mixes. Radio uses step 3. Mixes keep their ranked order                |
| No history                       | Every taste 0.25: quick picks and `forYou` are random (seeded), mixes `supermix`, `discover` and the biggest style clusters |
| Fewer than 8 played songs        | No `replay` mix                                                                                                             |

With recommendations off (`users.recommendationsEnabled = FALSE`), quick picks return `SongController::getRandom()`,
mixes and radio return `[]`, a mix 404 and `sortBy=forYou` falls back to the endpoint's default sort
(`Api::listOptions()`). The web player also hides autoplay, the "For you" sort and the "Not interested" menu items.
Plays and skips are recorded either way, only `historyPaused` stops that.

## Duplicate detection

On upload, PHP fingerprints the FLAC Max file with `fpcalc -raw -plain -length 120` (`Converter::fingerprint()`): the
32-bit values, packed little-endian and base64 encoded. NULL means fpcalc is missing (the analyzer fills it in later),
`''` means the file could not be fingerprinted.

`AudioController::findDuplicates()`:

1. Fingerprints with fewer than 30 values are ignored.
2. Candidates: songs whose length is within `max(10 s, 5 %)` of the upload.
3. Candidates without fingerprint are fingerprinted on the fly and saved, at most 20 per call.
4. `fingerprintSimilarity()`: alignment by voting. Each value of the candidate is indexed (at most 4 positions per
   value, so silence doesn't dominate), equal values vote for the offset `j - i`. Offset 0 and the 3 most voted offsets
   are tried. Similarity is `1 - bit errors / (32 * compared values)`, with at least 30 compared values (about 4 s).
5. Matches with similarity >= 0.8 are returned, best first.

Measured (comment at `DUPLICATE_SIMILARITY`): the same song as Opus 32 kbps >= 0.95, different songs about 0.51 (at most
0.58), two mixes of one track 0.90.

## Tuning

| Constant / expression                             | Value                                       | Location                                     |
|---------------------------------------------------|---------------------------------------------|----------------------------------------------|
| `NEUTRAL_TASTE`                                   | 0.25                                        | `controller/RecommendationController.php`    |
| `KERNEL_WIDTH`                                    | 0.1                                         | `controller/RecommendationController.php`    |
| `POSITIVE_SEEDS` / `NEGATIVE_SEEDS`               | 60 / 30                                     | `controller/RecommendationController.php`    |
| `TASTE_REFRESH_SECONDS` / `TASTE_MAX_AGE_SECONDS` | 600 / 86400                                 | `controller/RecommendationController.php`    |
| `TEMPERATURE`                                     | 0.3                                         | `controller/RecommendationController.php`    |
| `MIN_MIX_SONGS` / `MIX_SIZE`                      | 8 / 40                                      | `controller/RecommendationController.php`    |
| Signal weights and decays                         | see [Signals](#signals)                     | `RecommendationController::seeds()`          |
| Taste score weights                               | 0.8 / 0.2 / 0.4 / 0.2, 0.15 / 0.6 / 0.15    | `RecommendationController::computeTaste()`   |
| Pool decays `recent` / `month`                    | 7 / 30 days                                 | `RecommendationController::pool()`           |
| Freshness recovery                                | `30 * (1 + ln(1 + plays))` days, floor 0.02 | `RecommendationController::freshness()`      |
| Same-group penalty in `rank()`                    | 0.8 per earlier item                        | `RecommendationController::rank()`           |
| `pick()` look-ahead                               | 6                                           | `RecommendationController::pick()`           |
| Group score                                       | top 3, 0.6 / 0.4                            | `RecommendationController::rankGroups()`     |
| `QUICK_PICKS_NEW`                                 | 2                                           | `controller/RecommendationController.php`    |
| Quick picks score, recent-play damping            | 0.3, 0.15, 0.8, 1.5 h                       | `RecommendationController::quickPicks()`     |
| Quick picks per artist                            | 6 (played), 2 (new)                         | `RecommendationController::quickPicks()`     |
| Style mixes offered                               | 6                                           | `RecommendationController::mixes()`          |
| Mix scores                                        | see [Mixes](#mixes)                         | `RecommendationController::mixScores()`      |
| Mix covers                                        | top 40 songs, 4 covers                      | `RecommendationController::previewImages()`  |
| Mix flow choice                                   | 3 closest                                   | `RecommendationController::flowOrder()`      |
| Radio candidates                                  | 300 + exclusions                            | `RecommendationController::radio()`          |
| Radio score                                       | `sim^8`, 0.5, 0.9, 6 h                      | `RecommendationController::radio()`          |
| Radio fallback                                    | 0.001, same artist x10                      | `RecommendationController::radio()`          |
| Radio temperature / per artist                    | 0.4 / 5                                     | `RecommendationController::radio()`          |
| Radio seeds / exclusions (API)                    | last 10 / last 500                          | `api/v1/endpoints/recommendations/radio.php` |
| Autoplay seeds / exclusions / limit               | 5 / 300 / 20                                | `components/player.js` `extendQueue()`       |
| `LISTEN_MAX_SECONDS` / `LISTEN_RATIO`             | 240 / 0.5                                   | `controller/PlayController.php`              |
| `LISTEN_TOLERANCE_SECONDS`                        | 3                                           | `controller/PlayController.php`              |
| `LISTEN_EXPIRY_SECONDS`                           | 172800 (2 days)                             | `controller/PlayController.php`              |
| `BATCH_SIZE`                                      | 16                                          | `docker/analyzer/analyze.py`                 |
| `MAX_SECONDS`                                     | 1200                                        | `docker/analyzer/analyze.py`                 |
| `CLUSTER_SONGS` / `MAX_CLUSTERS`                  | 4 / 24                                      | `docker/analyzer/analyze.py`                 |
| k-means restarts / iterations                     | 4 / 50                                      | `docker/analyzer/analyze.py` `kmeans()`      |
| `POLL_SECONDS`                                    | 3600 (min 10)                               | `docker/analyzer/watcher.py`                 |
| `DUPLICATE_SIMILARITY`                            | 0.8                                         | `controller/AudioController.php`             |
| `MAX_LAZY_FINGERPRINTS`                           | 20                                          | `controller/AudioController.php`             |
| Duplicate length tolerance                        | `max(10 s, 5 %)`                            | `AudioController::findDuplicates()`          |

Changing `MODEL` in `docker/analyzer/common.py` makes the analyzer process every song again. Changing PHP constants
takes effect on the next taste computation; to force it, set `users.tasteUpdatedAt = NULL`.

## Performance

- There is no approximate vector index (no HNSW or IVFFlat). Every `<=>` is exact. Radio's
  `ORDER BY embedding <=> target LIMIT ...` is a sequential scan with a top-N sort over `audio_embedding`.
- `computeTaste()` compares every analyzed song with up to 90 seed embeddings (1280 dimensions each), about 900,000
  distances for 10,000 songs. The code comment states a few hundred ms for 10,000 songs. It then rewrites one
  `user_taste` row per song in the library. This runs at most every 10 minutes per active user, plus once per user after
  every analyzer run that analyzed songs.
- `pool()` reads the whole library on every request: `song` with `user_taste`, the user's plays aggregated per song
  (`plays_userid_playeddate_idx`), `audio_embedding`, a correlated subquery for the main artist per song
  (`releases_song_songid_idx`) and two `NOT IN` subqueries for "not interested". Scoring, ranking and picking are done
  in PHP over all songs.
- `mixes()` scores the pool up to 9 times (3 fixed, 6 style mixes) and hydrates up to 40 songs per mix for the covers.
- `forYou` lists rebuild the pool and the full ranking for every page. The group variants also load all of `in_album`,
  `releases_song` or `in_playlist`.
- `flowOrder()` computes all pairwise distances of the 40 mix songs in one query (1,560 pairs).
- `tasteOutdated()` uses `plays_userid_playeddate_idx` and `skips_userid_skippedat_idx`; the playlist check goes
  through `playlist_creatorid_idx` (there is no index on `in_playlist.addDate`).
- Analyzer: about 1.2 s per song with 4 threads on a desktop Ryzen, 2–3 s on a Ryzen 7 7730U (see the analyzer README).
  Clustering is in-memory NumPy over all embeddings and takes the full table each time.
