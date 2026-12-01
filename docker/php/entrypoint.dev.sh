#!/bin/sh
set -e

# Media directories (bind-mounted from ./data) must be writable by the PHP-FPM workers (www-data)
for dir in images/large images/thumbnail images/jpeg images/original audio/flac audio/flac-normal audio/opus audio/opus-medium audio/opus-low uploads; do
	mkdir -p "$BEATSTREAM_DATA_DIR/$dir"
	chown www-data:www-data "$BEATSTREAM_DATA_DIR/$dir" 2>/dev/null || true
done

# Install the Composer dependencies into the bind-mounted vendor/ on the first start
if [ -f composer.json ] && [ ! -f vendor/autoload.php ]; then
	runuser -u www-data -- env COMPOSER_HOME=/tmp/composer composer install --no-interaction --no-progress \
		|| echo "WARNING: composer install failed, run it manually: docker compose exec php composer install"
fi

# Create the database if it is missing and apply new migrations (database/migrations) before PHP-FPM starts.
# After adding a migration: docker compose restart php   (or: docker compose exec php php database/migrate.php)
if [ "$1" = "php-fpm" ] && [ "${BEATSTREAM_AUTO_MIGRATE:-1}" != "0" ]; then
	php database/migrate.php --wait=60 \
		|| echo "WARNING: database migration failed (see above), fix it and run: docker compose exec php php database/migrate.php"
fi

exec docker-php-entrypoint "$@"
