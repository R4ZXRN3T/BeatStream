# BeatStream analyzer

Computes what the recommendations need from the audio itself, so they don't depend on genre tags:

- **Embeddings:** [Discogs-EffNet](https://essentia.upf.edu/models.html#discogs-effnet) (Music Technology Group,
  Universitat Pompeu Fabra) turns every song into 1280 numbers describing how it sounds. Songs that sound alike get
  similar numbers (cosine similarity), the same song in another quality gets nearly the same ones (FLAC vs. MP3
  96 kbps: 0.9993). Stored in `audio_embedding` (pgvector), together with the probabilities of the model's 400
  Discogs styles.
- **Style clusters:** k-means over all embeddings, √(songs ÷ 4) groups (e.g. 5 for 100 songs, at most 24), named
  after their most typical styles. They are the style mixes on the home page (`style_cluster`). Rebuilt after every
  analysis, starting from the previous clusters, so they change gradually.
- **Fingerprints:** Chromaprint (`fpcalc`) of songs uploaded before fingerprints existed. New uploads are
  fingerprinted by PHP right away (duplicate detection, see `AudioController::findDuplicates()`).

`RecommendationController` (PHP) does the rest at request time: the user's taste, the home page, discover lists,
mixes and radio.

## How it runs

The container runs `watcher.py`, which only waits (about 20 MB of memory). PHP sends `NOTIFY beatstream_analyzer`
after uploads; the watcher then starts `analyze.py` as a separate process, which loads the model (about 350 MB while
it runs), analyzes everything that is pending and exits, so the memory is freed again. As a fallback the watcher also
checks the database every `ANALYZER_POLL_SECONDS` (default one hour).

After updating from a version without the analyzer, the first start analyzes the whole library. Speed with
4 threads: about 1.2 s per song on a desktop Ryzen, 2–3 s on a mobile CPU like the Ryzen 7 7730U. The analysis runs
with a lower priority than PHP, and the container may use at most `ANALYZER_CPUS` cores (default 4), so the server
stays responsive. A GPU is not used and not needed.

Without the analyzer everything else keeps working, the recommendations then only use the listening history and the
artists.

## Settings

| Variable                | Default            | Description                                        |
|-------------------------|--------------------|----------------------------------------------------|
| `DB_*`                  | as the PHP service | Database connection                                |
| `ANALYZER_THREADS`      | 4                  | Threads of the model                               |
| `ANALYZER_CPUS`         | 4                  | CPU limit of the container (compose)               |
| `ANALYZER_POLL_SECONDS` | 3600               | Fallback check for work, besides the notifications |
| `ANALYZER_LOG_LEVEL`    | INFO               | `DEBUG` for more output                            |

ONNX Runtime's Linux builds contain Microsoft telemetry. The image sets `ORT_DISABLE_TELEMETRY=1` and
`analyze.py` turns it off as well, so nothing is sent anywhere. The model is downloaded once when the image is built.

## By hand

```shell
docker compose exec analyzer python analyze.py                 # analyze what is pending now
docker compose exec analyzer python analyze.py --retry-failed  # also files whose analysis failed before
docker compose exec analyzer python analyze.py --all           # analyze every song again
docker compose exec analyzer python analyze.py --recluster     # only rebuild the style clusters
docker compose logs -f analyzer
```

The progress is also shown in *Settings → Recommendations*.

## License of the model

Discogs-EffNet is licensed CC BY-NC-SA 4.0 (non-commercial use), see https://essentia.upf.edu/models.html. Essentia
itself is AGPL-3.0, ONNX Runtime MIT.

## Database

The embeddings need the [pgvector](https://github.com/pgvector/pgvector) extension, so the database runs the image
`pgvector/pgvector:pg<version>` (the official PostgreSQL image with pgvector) instead of `postgres:<version>-alpine`.
It reads the existing data directory, the collation doesn't change because the database uses PostgreSQL's builtin
locale provider. Migration `0004_recommendations.sql` stops with a clear message if pgvector is missing.
