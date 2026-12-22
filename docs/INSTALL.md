# Installation Guide

This guide will help you install and set up the project on your local machine.

## Development with Docker (recommended)

The only requirement is [Docker](https://docs.docker.com/get-docker/) (Docker Desktop on Windows/macOS).

```shell
docker compose up -d --build
```

Then open <http://localhost:8080>. Four containers are started (see `compose.yaml`):

| Service    | What                                                                                                                                                      |
|------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------|
| `nginx`    | Web server, `docker/nginx/dev.conf` (the `.htaccess` rules as nginx config)                                                                               |
| `php`      | PHP-FPM (latest PHP) with pdo_pgsql, ffmpeg, libvips, Chromaprint, Composer and Xdebug                                                                    |
| `postgres` | PostgreSQL with pgvector. The `php` container creates the tables when it starts (`database/migrate.php`)                                                  |
| `analyzer` | Audio analysis for the recommendations, see `docker/analyzer/README.md`. Its Python code is bind-mounted, `docker compose restart analyzer` after changes |

Everything is bind-mounted, nothing has to be rebuilt while developing:

- the source code, opcache and HTTP caching are disabled, so changes show up on the next request
- `data/images` and `data/audio`: uploaded media. Mounted outside the web root, files are only delivered through the
  API (`/api/v1/images/{id}`, `/api/v1/audio/{id}`)
- `data/postgres`: the database files

Settings (ports, credentials, PHP/PostgreSQL version, Xdebug) can be changed in a `.env` file, see `.env.example`.

Useful commands:

```shell
docker compose logs -f php                      # PHP errors
docker compose exec php php cleanupJob.php      # CLI scripts
docker compose exec php composer install
docker compose exec php php database/migrate.php --status   # applied/pending database migrations
docker compose restart php                      # after changing docker/php/*.ini or *.conf
docker compose up -d --build                    # after changing the Dockerfile
docker compose down                             # stop (data/ is kept)
```

### Database schema and migrations

The schema is versioned in `database/migrations` (`0001_initial_schema.sql`, then one file per change).
`database/migrate.php` creates the database if it does not exist and applies the pending
migrations. The `php` container runs it on every start, so after pulling changes or adding a migration a
`docker compose restart php` is enough. How to write a migration: `database/migrations/README.md`.

The database is reachable from the host on `localhost:5432` (user/password/database `beatstream`), e.g. for the
PhpStorm database tools.

### Windows

- Docker Desktop bind mounts from Windows folders are slow and PostgreSQL may refuse to start in `data/postgres`
  (`wrong ownership`/`permissions` errors). Best is to clone the project inside WSL2 (e.g. `\\wsl$\Ubuntu\home\...`)
  and run `docker compose` there. Otherwise keep the database in a Docker volume, see below.

### Database in a Docker volume instead of `data/postgres`

```shell
docker volume create beatstream_pgdata    # once
```

and set `POSTGRES_DATA=pgdata` in `.env` (the postgres entrypoint sets up the volume's permissions and runs PostgreSQL
as its own `postgres` user). The volume is declared `external`, so `docker compose down -v` does not delete it. It is
still lost by `docker volume rm`, `docker system prune --volumes` or resetting/uninstalling Docker Desktop, so make
backups.

### Backups

```shell
tools/backup.sh              # database + media into backups/<date>_<time>/
tools/backup.sh --no-media   # database only
tools/backup.sh --keep 14    # afterwards delete all but the newest 14 backups
```

Runs on the host (Linux/macOS shell, WSL or Git Bash) while the containers are running. The restore commands are at
the top of the script. Copy `backups/` to another disk from time to time.

A new PostgreSQL major version (`POSTGRES_VERSION`) can't open the data directory of the old one, so upgrades also
go through a backup: back up, change the version, start with an empty `data/postgres` (or volume), restore the dump.

## Production with Docker

The release image `<namespace>/beatstream` (`prod` target of the `Dockerfile`) runs nginx and PHP-FPM in one
container, with the code inside the image: PHP's production `php.ini`, OPcache (no timestamp checks) with the tracing
JIT, and nginx with gzip, an open file cache and browser caching for static assets. It listens on port 80, uploaded
media goes into the volume `/srv/beatstream/data`.

Build and push it to Docker Hub (`docker-bake.hcl`, amd64 + arm64, tagged with the version and `latest`):

```shell
docker login
VERSION=1.0.0 docker buildx bake --push                          # PowerShell: $env:VERSION="1.0.0"; docker buildx bake --push
VERSION=1.0.0 PLATFORMS=linux/amd64 docker buildx bake --load    # local test build only
```

Run it with `compose.prod.yaml` (set at least `DB_PASSWORD` in `.env`):

```shell
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml exec -u www-data beatstream php cleanupJob.php --apply   # e.g. from cron
```

On every start the container creates the database (if `DB_USER` may create databases and it does not exist yet) and
the tables, and applies new migrations from `database/migrations` before nginx and PHP-FPM start. If a migration
fails the container stops, see `docker compose -f compose.prod.yaml logs beatstream`. Updating BeatStream is
therefore just:

```shell
tools/backup.sh                                     # optional, but migrations change the database
docker compose -f compose.prod.yaml pull
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml run --rm beatstream php database/migrate.php --status
```

### Recommendations (analyzer, pgvector)

The `analyzer` service (image `<namespace>/beatstream-analyzer`, amd64 only, built by `docker buildx bake` together
with the main image) analyzes how songs sound for the recommendations, see `docker/analyzer/README.md`. Only a small
watcher runs all the time, the model is loaded while songs are analyzed and freed afterwards. On the first start it
analyzes the whole library (2–3 s per song on a mobile CPU), afterwards only new uploads.
`ANALYZER_THREADS` and `ANALYZER_CPUS` (default 4 each) limit how much CPU it uses.

The database needs the pgvector extension, `compose.prod.yaml` therefore uses the image `pgvector/pgvector:pg19`
instead of `postgres:19-alpine`. It uses the same data directory, so updating from an older version is: make a backup
(`tools/backup.sh`), update `compose.prod.yaml`, then `docker compose -f compose.prod.yaml pull` and `up -d`. With an
external PostgreSQL server, install pgvector there; migration `0004_recommendations.sql` stops with a message if it is
missing.

After updating from a version without volume normalization and waveforms, analyze the existing songs once (otherwise
each song is analyzed on its first play, which takes about a second):

```shell
docker compose -f compose.prod.yaml exec -u www-data beatstream php tools/analyze_audio.php
```

`BEATSTREAM_AUTO_MIGRATE=0` turns that off (then run `database/migrate.php` yourself), `BEATSTREAM_DB_WAIT` is how
long the container waits for the database server (default 60 seconds). The same works with any external
PostgreSQL server, the image needs no SQL files mounted.

Settings via environment variables: `PHP_SESSION_COOKIE_SECURE=1` (only behind HTTPS), `PHP_FPM_PM_MAX_CHILDREN`,
`PHP_MEMORY_LIMIT`, `PHP_OPCACHE_MEMORY`, `PHP_OPCACHE_JIT` (`disable` to turn the JIT off).

Files above 16 MiB are uploaded in chunks of `BEATSTREAM_UPLOAD_CHUNK_SIZE` MiB (default 32, see "Chunked uploads"
in `docs/DOCUMENTATION.md`), so behind Cloudflare (at most 100 MB per request) or another proxy with a request size
limit large lossless files can still be uploaded. Keep it below the proxy's limit. Unfinished uploads are kept in
`uploads/` of the data directory for a day.

### Scrobbling (ListenBrainz, Last.fm)

Users can connect ListenBrainz and Last.fm in *Settings → Scrobbling*. BeatStream then sends "now playing" when a song
starts and submits it once it was listened to for half its length or 4 minutes (the same point at which it counts as a
play). Their tokens are stored encrypted in the database.

| Setting                           | Default                | Meaning                                                                                        |
|-----------------------------------|------------------------|------------------------------------------------------------------------------------------------|
| `BEATSTREAM_SECRET_KEY`           | –                      | Encrypts the tokens, at least 32 characters (`openssl rand -base64 32`). Required              |
| `BEATSTREAM_LISTENBRAINZ_HOSTS`   | `api.listenbrainz.org` | ListenBrainz servers users may use (hosts, optionally `host:port`, space separated), `*` = any |
| `BEATSTREAM_LASTFM_API_KEY`       | –                      | [Last.fm API account](https://www.last.fm/api/account/create), Last.fm is hidden without it    |
| `BEATSTREAM_LASTFM_SHARED_SECRET` | –                      | Shared secret of the Last.fm API account                                                       |

Without `BEATSTREAM_SECRET_KEY` scrobbling is turned off. Keep it with your backups: if it changes, the stored tokens
can't be decrypted anymore and users have to reconnect. The server sends requests to the ListenBrainz servers users
enter, so `BEATSTREAM_LISTENBRAINZ_HOSTS` only allows the official one by default. Add the self-hosted servers you
trust,
`*` allows every server (including addresses in your local network, so only use it if you trust all users).

Plays that could not be submitted (service down) are retried with the user's next play and by
`php cleanupJob.php --apply`, so run it regularly (e.g. hourly from cron) for timely retries.

### Registration and rate limits

`BEATSTREAM_ALLOW_REGISTRATION=0` turns off sign ups (also works in development): the sign up links disappear and
`POST /api/v1/auth/signup` returns 403. Admins can still create accounts in the admin area. Create your own admin
account before turning it off.

nginx limits the requests per client IP. Requests above the limit are answered with `429 Too Many Requests`:

| Setting                            | Default | Meaning                                                              |
|------------------------------------|---------|----------------------------------------------------------------------|
| `BEATSTREAM_RATE_LIMIT`            | `1`     | `0` turns all limits off                                             |
| `BEATSTREAM_RATE_LIMIT_RPS`        | `20`    | Requests per second to pages and the API (static files are free)     |
| `BEATSTREAM_RATE_LIMIT_BURST`      | `500`   | Requests above that rate allowed at once (pages load covers in bulk) |
| `BEATSTREAM_RATE_LIMIT_AUTH`       | `10`    | Logins and sign ups per minute                                       |
| `BEATSTREAM_RATE_LIMIT_AUTH_BURST` | `20`    | Logins and sign ups above that rate allowed at once                  |

A person never comes close to these, even a household or office behind one IP, but a flood from one address is cut
down to 20 requests per second and password guessing / sign up spam to 10 attempts per minute.

The limits need the real client IP. Behind a reverse proxy every request comes from the proxy, so for requests from
`BEATSTREAM_TRUSTED_PROXIES` the address in the `BEATSTREAM_REAL_IP_HEADER` header is used instead. The default
(loopback and the private networks, header `X-Forwarded-For`) fits a proxy on the same host or in Docker and
Cloudflare Tunnel. If Cloudflare connects to the server directly, set `BEATSTREAM_TRUSTED_PROXIES` to Cloudflare's
ranges (<https://www.cloudflare.com/ips/>) and `BEATSTREAM_REAL_IP_HEADER=CF-Connecting-IP`, otherwise all visitors
share the limits of a few Cloudflare addresses. `docker compose -f compose.prod.yaml logs beatstream` shows the
client IPs nginx sees.
Code changes need a new image, OPcache never rereads files.

## Manual installation

- **PHP 8.5** or higher with **pdo_pgsql**, **zip** and **fileinfo** extensions
- A web server like **Apache** (`.htaccess`) or **nginx** (`beatstream.nginx.conf`). `globals.php` has to be
  auto-prepended (`auto_prepend_file`).
- **PostgreSQL** (17 or newer recommended). The connection is configured with the environment variables `DB_HOST`,
  `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASSWORD`. Create the database and the tables with
  `php database/migrate.php`, and run it again after every update.
- The **pgvector** extension for PostgreSQL (recommendations).
- **ffmpeg** installed and accessible from your system's PATH.
- **Chromaprint** (`fpcalc`) in the PATH, e.g. `chromaprint` (Alpine) or `libchromaprint-tools` (Debian/Ubuntu), to
  recognize uploads of songs that already exist.
- Optional: the analyzer (`docker/analyzer`, Python 3.13 on x86_64 Linux, `pip install -r requirements.txt`, then run
  `watcher.py` with the database variables) for recommendations based on how songs sound.
- **libvips 8.15+** command line tools (`vips`) in the PATH of the PHP process, e.g. `vips-tools` (Alpine),
  `libvips-tools` (Debian/Ubuntu) or `libvips` (Arch). Install the HEIF module as well for HEIC/AVIF uploads.
- **Composer**
- Uploaded media is stored in `data/` (blocked by `data/.htaccess`). Set `BEATSTREAM_DATA_DIR` to move it outside the
  web root.
