# Installation Guide

This guide will help you install and set up the project on your local machine.

## Development with Docker (recommended)

The only requirement is [Docker](https://docs.docker.com/get-docker/) (Docker Desktop on Windows/macOS).

```shell
docker compose up -d --build
```

Then open <http://localhost:8080>. Three containers are started (see `compose.yaml`):

| Service    | What                                                                                  |
|------------|---------------------------------------------------------------------------------------|
| `nginx`    | Web server, `docker/nginx/dev.conf` (the `.htaccess` rules as nginx config)           |
| `php`      | PHP-FPM (latest PHP) with pdo_pgsql/pdo_mysql, ffmpeg, libvips, Composer and Xdebug   |
| `postgres` | PostgreSQL, the schema in `database/schema.pgsql.sql` is created on the first start   |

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
docker compose restart php                      # after changing docker/php/*.ini or *.conf
docker compose up -d --build                    # after changing docker/php/Dockerfile
docker compose down                             # stop (data/ is kept)
```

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

and set `POSTGRES_DATA=pgdata` and `POSTGRES_CONTAINER_USER=0:0` in `.env` (the entrypoint then starts as root, sets
up the volume and runs PostgreSQL as its own `postgres` user). The volume is declared `external`, so `docker compose down -v` does not
delete it. It is still lost by `docker volume rm`, `docker system prune --volumes` or resetting/uninstalling Docker
Desktop, so make backups.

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

### MySQL / MariaDB

The SQL in the code runs on both PostgreSQL and MySQL/MariaDB (see the rules in `controller/Database.php`), only the
schema differs: `database/schema.mysql.sql`. To use MariaDB, set `DB_DRIVER=mysql`, `DB_HOST` and `DB_PORT` in
`.env`. Databases created with the old schema need `RENAME TABLE user TO users;` first.

### Migrating an existing MySQL/MariaDB database

1. Start the containers once so the empty PostgreSQL schema is created.
2. Run the migration on the host (needs the `pdo_mysql` and `pdo_pgsql` extensions, XAMPP has both). The MySQL
   connection defaults to the old `config.php`:
   ```shell
   php -d extension=pdo_pgsql tools/migrate_mysql_to_pgsql.php --pgsql-password=beatstream
   ```
   Everything runs in one transaction. Use `--truncate` to run it again, `--help` for all options.
3. Media files belong in `data/images/{large,thumbnail,jpeg,original}` and `data/audio/{flac,opus}`.

## Manual installation

- **PHP 8.2** or higher with **pdo_pgsql** (or **pdo_mysql**), **zip** and **fileinfo** extensions
- A web server like **Apache** (`.htaccess`) or **nginx** (`beatstream.nginx.conf`). `globals.php` has to be
  auto-prepended (`auto_prepend_file`).
- **PostgreSQL** (`database/schema.pgsql.sql`) or **MySQL/MariaDB** (`database/schema.mysql.sql`). The connection is
  configured with the environment variables `DB_DRIVER` (`pgsql` or `mysql`), `DB_HOST`, `DB_PORT`, `DB_NAME`,
  `DB_USER` and `DB_PASSWORD`.
- **ffmpeg** installed and accessible from your system's PATH.
- **libvips 8.15+** command line tools (`vips`) in the PATH of the PHP process, e.g. `vips-tools` (Alpine),
  `libvips-tools` (Debian/Ubuntu) or `libvips` (Arch). Install the HEIF module as well for HEIC/AVIF uploads.
- **Composer**
- Uploaded media is stored in `data/` (blocked by `data/.htaccess`). Set `BEATSTREAM_DATA_DIR` to move it outside the
  web root.
