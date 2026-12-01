#!/bin/sh
set -e

# The media directories must exist and be writable by the PHP-FPM workers (www-data). Named volumes get them from the
# image, but an empty host directory mounted to $BEATSTREAM_DATA_DIR does not.
for dir in images/large images/thumbnail images/jpeg images/original audio/flac audio/flac-normal audio/opus audio/opus-medium audio/opus-low uploads; do
	mkdir -p "$BEATSTREAM_DATA_DIR/$dir" 2>/dev/null || true
	chown www-data:www-data "$BEATSTREAM_DATA_DIR/$dir" 2>/dev/null || true
done

# nginx: rate limits and trusted reverse proxies from the environment (BEATSTREAM_RATE_LIMIT*, BEATSTREAM_TRUSTED_PROXIES,
# BEATSTREAM_REAL_IP_HEADER, see docker/nginx/beatstream-nginx-config.sh). Invalid values stop the container.
if [ "$1" = "beatstream-start" ]; then
	beatstream-nginx-config
	nginx -t -q
fi

# Database: create it if it is missing and apply the pending migrations (database/migrations, see database/migrate.php).
# The container stops if that fails, so it never serves requests with an outdated schema.
# Only before the default command, so other commands still work when migrating fails, e.g.
#   docker compose -f compose.prod.yaml run --rm beatstream php database/migrate.php --status
# BEATSTREAM_AUTO_MIGRATE=0 turns it off (then run database/migrate.php yourself after every update).
if [ "$1" = "beatstream-start" ] && [ "${BEATSTREAM_AUTO_MIGRATE:-1}" != "0" ]; then
	php /var/www/beatstream/database/migrate.php --wait="${BEATSTREAM_DB_WAIT:-60}"
fi

# Default command: beatstream-start (nginx + PHP-FPM). Anything else runs instead, e.g.
#   docker run --rm <image> php cleanupJob.php
exec docker-php-entrypoint "$@"
