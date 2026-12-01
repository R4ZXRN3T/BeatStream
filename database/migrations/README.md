# Database migrations

`database/migrate.php` creates the database if it is missing and applies every migration in this directory that
is not recorded in the `schema_migrations` table yet, in ascending version order. The Docker images run it on
every start (production: before nginx/PHP-FPM, the container stops if a migration fails; development: before
PHP-FPM). Without Docker, run it after every update:

```shell
php database/migrate.php            # apply pending migrations
php database/migrate.php --status   # show applied/pending migrations, change nothing
```

## File names

```
<version>_<name>.sql   SQL statements
<version>_<name>.php   for data migrations that need PHP
```

The version is the number in front (`0002`, padded to four digits so the files sort correctly), every version may
only exist once. `0001` is the schema as of November 2026.

## Rules

- **Never change a migration that was released.** It is not applied again, so the change only reaches new
  installations. Add a new migration instead (`migrate.php` warns when the checksum of an applied file changes).
- New camelCase columns also go into `Database::COLUMN_NAMES` (PostgreSQL returns them lowercase).
- Every migration runs in a transaction, a failing one is rolled back completely. Statements that can't run inside
  a transaction (e.g. `CREATE INDEX CONCURRENTLY`) are therefore not possible.
- SQL files are split at `;` (strings, comments and `$$` dollar quotes are handled).
- A PHP migration returns a function. It runs in the migration's transaction, so don't start transactions in it (no
  `Database::transaction()`), and it must not create files (it runs as root in Docker):

  ```php
  <?php
  return function (PDO $db): void {
  	// The Database helpers use the same connection:
  	Database::execute("UPDATE playlist SET isPublic = ? WHERE kind = ?", [false, 'likes']);
  };
  ```
- Long-running work (e.g. converting audio) does not belong in a migration, it would delay every container start.
  Write a tool in `tools/` instead.

## Databases from before the migrations

A database that has the BeatStream tables but no `schema_migrations` table (created from the old
`database/schema.pgsql.sql`) is recognized on the first run: migration `0001` is recorded as applied without running
it. Databases from before November 2026 (without the `plays` table) are not supported, `migrate.php` stops with an
error in that case.
