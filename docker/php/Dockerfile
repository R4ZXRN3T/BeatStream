# syntax=docker/dockerfile:1

# BeatStream PHP-FPM image
#   base: PHP, extensions, ffmpeg and libvips, shared by every environment
#   dev:  development image used by compose.yaml. The code is bind-mounted, not copied into the image.
# A production stage (code copied in, opcache on, no Xdebug) can later be added on top of "base".

# Latest PHP release. If an extension does not support it yet, build with --build-arg PHP_VERSION=8.5 (or set it in .env)
ARG PHP_VERSION=8.6

FROM php:${PHP_VERSION}-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# ffmpeg/ffprobe convert uploaded audio (converter.php), the libvips CLI converts uploaded images
# (controller/ImageController.php). vips-heif adds HEIC/AVIF support.
RUN apk add --no-cache ffmpeg vips-tools vips-heif

# pdo and fileinfo are part of the base image. Both database drivers, see DB_DRIVER in dbConnection.php
RUN install-php-extensions pdo_pgsql pdo_mysql zip

WORKDIR /var/www/beatstream


FROM base AS dev

ARG PHP_VERSION

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache git unzip shadow

# Xdebug often supports a new PHP release only a few weeks after it, so it must not break the build.
RUN install-php-extensions xdebug || echo "WARNING: Xdebug is not available for PHP ${PHP_VERSION} yet, continuing without it"

COPY --chmod=755 entrypoint.dev.sh /usr/local/bin/beatstream-entrypoint

ARG UID=1000
ARG GID=1000

# Give www-data the host user's IDs so files PHP creates in bind mounts stay editable on Linux hosts
# (Docker Desktop on Windows/macOS maps ownership itself and ignores this)
RUN groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g www-data www-data

ENTRYPOINT ["beatstream-entrypoint"]
CMD ["php-fpm"]
