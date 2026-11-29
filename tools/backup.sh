#!/usr/bin/env bash
# Backs up the PostgreSQL database (pg_dump) and the media files (data/images, data/audio) of the
# Docker environment into backups/<date>_<time>/. Run it from the host (Linux/macOS shell, WSL or Git Bash).
#
# Usage: tools/backup.sh [--no-media] [--keep N]
#   --no-media  only back up the database (media can be large)
#   --keep N    afterwards delete all but the newest N backups (default: keep everything)
#
# Restore (stop the php container first, so nothing writes in between):
#   docker compose exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists' \
#       < backups/<date>_<time>/database.dump
#   tar -xf backups/<date>_<time>/media.tar -C data
#
# The dump also works with newer PostgreSQL versions, so this is how to upgrade POSTGRES_VERSION:
# backup, switch the version and start with an empty data directory/volume, restore.
#
# Copy backups/ to another disk or machine regularly. A backup on the same disk does not survive a disk failure.

set -euo pipefail

cd "$(dirname "$0")/.."

media=true
keep=0
while [ $# -gt 0 ]; do
	case "$1" in
		--no-media) media=false ;;
		--keep)
			keep="${2:-}"
			[[ "$keep" =~ ^[0-9]+$ ]] || { echo "--keep needs a number" >&2; exit 64; }
			shift
			;;
		-h | --help) sed -n '2,18p' "$0"; exit 0 ;;
		*) echo "Unknown option: $1 (see --help)" >&2; exit 64 ;;
	esac
	shift
done

if [ -z "$(docker compose ps --status running --quiet postgres)" ]; then
	echo "The postgres container is not running. Start it with: docker compose up -d postgres" >&2
	exit 1
fi

mkdir -p backups
# Backups contain password hashes and API keys, never serve them (nginx blocks backups/ as well)
[ -f backups/.htaccess ] || echo "Require all denied" > backups/.htaccess

target="backups/$(date +%Y-%m-%d_%H%M%S)"
partial="$target.partial"
mkdir "$partial"
# Only complete backups get their final name
trap 'rm -rf "$partial"' EXIT

echo "Dumping the database..."
# shellcheck disable=SC2016 # the variables are expanded inside the container
docker compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --format=custom' > "$partial/database.dump"
# Fails if the dump is incomplete or unreadable
docker compose exec -T postgres pg_restore --list < "$partial/database.dump" > /dev/null

if $media; then
	echo "Archiving media..."
	tar -cf "$partial/media.tar" -C data images audio
fi

mv "$partial" "$target"
trap - EXIT
echo "Backup written to $target ($(du -sh "$target" | cut -f1))"

if [ "$keep" -gt 0 ]; then
	find backups -mindepth 1 -maxdepth 1 -type d -name '20*' ! -name '*.partial' | sort -r | tail -n "+$((keep + 1))" |
		while read -r old; do
			echo "Deleting old backup $old"
			rm -rf "$old"
		done
fi
