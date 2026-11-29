#!/bin/sh
set -e

# Media directories (bind-mounted from ./data) must be writable by the PHP-FPM workers (www-data)
for dir in images/large images/thumbnail images/jpeg images/original audio/flac audio/opus; do
	mkdir -p "$BEATSTREAM_DATA_DIR/$dir"
	chown www-data:www-data "$BEATSTREAM_DATA_DIR/$dir" 2>/dev/null || true
done

# Install the Composer dependencies into the bind-mounted vendor/ on the first start
if [ -f composer.json ] && [ ! -f vendor/autoload.php ]; then
	runuser -u www-data -- env COMPOSER_HOME=/tmp/composer composer install --no-interaction --no-progress \
		|| echo "WARNING: composer install failed, run it manually: docker compose exec php composer install"
fi

exec docker-php-entrypoint "$@"
