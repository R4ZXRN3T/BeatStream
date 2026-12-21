# syntax=docker/dockerfile:1

# BeatStream images. Build context is the repository root (see .dockerignore).
#   base:  PHP, extensions, ffmpeg and libvips, shared by every environment
#   dev:   development image used by compose.yaml. The code is bind-mounted, not copied into the image.
#   build: production source tree (code + Composer dependencies)
#   prod:  release image, nginx + PHP-FPM in one container with the code baked in (opcache + JIT, production
#          php.ini, HTTP caching). Default target.
#
# The release image is built and pushed with docker-bake.hcl, run it with compose.prod.yaml.

# Latest PHP release. If an extension does not support it yet, build with --build-arg PHP_VERSION=8.5 (or set it in .env)
ARG PHP_VERSION=8.6

FROM php:${PHP_VERSION}-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# ffmpeg/ffprobe convert uploaded audio (converter.php), the libvips CLI converts uploaded images
# (controller/ImageController.php). vips-heif adds HEIC/AVIF support. chromaprint (fpcalc) fingerprints uploaded
# audio to recognize songs that already exist (AudioController::findDuplicates()).
RUN apk add --no-cache ffmpeg vips-tools vips-heif chromaprint

# pdo and fileinfo are part of the base image
RUN install-php-extensions pdo_pgsql zip

WORKDIR /var/www/beatstream


# ---------------------------------------------------------------------------------------------------------------------
# Development
# ---------------------------------------------------------------------------------------------------------------------
FROM base AS dev

ARG PHP_VERSION

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache git unzip shadow

# Xdebug often supports a new PHP release only a few weeks after it, so it must not break the build.
RUN install-php-extensions xdebug || echo "WARNING: Xdebug is not available for PHP ${PHP_VERSION} yet, continuing without it"

COPY --chmod=755 docker/php/entrypoint.dev.sh /usr/local/bin/beatstream-entrypoint

ARG UID=1000
ARG GID=1000

# Give www-data the host user's IDs so files PHP creates in bind mounts stay editable on Linux hosts
# (Docker Desktop on Windows/macOS maps ownership itself and ignores this)
RUN groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g www-data www-data

ENTRYPOINT ["beatstream-entrypoint"]
CMD ["php-fpm"]


# ---------------------------------------------------------------------------------------------------------------------
# Release: source tree
# ---------------------------------------------------------------------------------------------------------------------
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Dependencies first, so they are only reinstalled when composer.json/composer.lock change.
# composer.lock is optional (the glob matches nothing if it is missing), commit it for reproducible releases.
COPY composer.json composer.loc[k] ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install \
        --no-dev --no-interaction --no-progress --prefer-dist --no-scripts \
        --optimize-autoloader --classmap-authoritative \
    && rm /usr/local/bin/composer

# Everything else that is not excluded by .dockerignore. docker/ only holds the image configuration.
COPY --exclude=docker . .


# ---------------------------------------------------------------------------------------------------------------------
# Release: nginx + PHP-FPM (default target)
# ---------------------------------------------------------------------------------------------------------------------
FROM base AS prod

ARG VERSION=dev
LABEL org.opencontainers.image.title="BeatStream" \
      org.opencontainers.image.description="BeatStream music streaming platform (nginx + PHP-FPM)" \
      org.opencontainers.image.source="https://github.com/R4ZXRN3T/BeatStream" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version="${VERSION}"

# bash runs docker/php/start.prod.sh, which keeps nginx and PHP-FPM running side by side
RUN apk add --no-cache nginx bash

# OPcache is always compiled in since PHP 8.5, older images only ship it as a shared extension that must be enabled
RUN php -m | grep -q 'Zend OPcache' || docker-php-ext-enable opcache

# Production defaults from PHP itself, then BeatStream's settings on top (opcache, JIT, limits, sessions).
# The pool file is named zzz-* so it overrides the official image's zz-docker.conf (listen address).
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/php.prod.ini "$PHP_INI_DIR/conf.d/zz-beatstream.ini"
COPY docker/php/fpm-pool.prod.conf /usr/local/etc/php-fpm.d/zzz-beatstream.conf
COPY docker/nginx/prod.conf /etc/nginx/nginx.conf
# Rate limits and trusted proxies from the environment, regenerated on every start (BEATSTREAM_RATE_LIMIT*, ...)
COPY --chmod=755 docker/nginx/beatstream-nginx-config.sh /usr/local/bin/beatstream-nginx-config
COPY --chmod=755 docker/php/entrypoint.prod.sh /usr/local/bin/beatstream-entrypoint
COPY --chmod=755 docker/php/start.prod.sh /usr/local/bin/beatstream-start

# Runtime tuning, can be overridden with "docker run -e" / compose "environment".
# BEATSTREAM_AUTO_MIGRATE: create the database and apply the migrations on start (entrypoint.prod.sh),
# BEATSTREAM_DB_WAIT: seconds to wait for the database server before giving up.
ENV BEATSTREAM_DATA_DIR=/srv/beatstream/data \
    BEATSTREAM_AUTO_MIGRATE=1 \
    BEATSTREAM_DB_WAIT=60 \
    PHP_FPM_PM_MAX_CHILDREN=20 \
    PHP_FPM_PM_START_SERVERS=4 \
    PHP_FPM_PM_MIN_SPARE_SERVERS=2 \
    PHP_FPM_PM_MAX_SPARE_SERVERS=8 \
    PHP_FPM_PM_MAX_REQUESTS=1000

# Fail the build on config errors instead of at container start (nginx with the default limits)
RUN beatstream-nginx-config && php-fpm --test && nginx -t

# Code is owned by root and read-only for the PHP-FPM workers (www-data) and nginx. Only the data directory is writable.
COPY --link --from=build /var/www/beatstream /var/www/beatstream

RUN for dir in images/large images/thumbnail images/jpeg images/original audio/flac audio/flac-normal audio/opus audio/opus-medium audio/opus-low uploads; do \
        mkdir -p "$BEATSTREAM_DATA_DIR/$dir"; \
    done \
    && chown -R www-data:www-data "$BEATSTREAM_DATA_DIR"

# Uploaded images and audio. Mount a named volume or a host directory here, otherwise uploads are lost with the container.
VOLUME /srv/beatstream/data

EXPOSE 80

# /healthz goes through nginx to PHP-FPM's ping, so it fails if either of them does not answer
# (start-period also covers the database migrations, which run before nginx and PHP-FPM start)
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --start-interval=2s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1/healthz || exit 1

ENTRYPOINT ["beatstream-entrypoint"]
CMD ["beatstream-start"]
