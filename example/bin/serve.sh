#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

# Explicit development convenience: reuse this checkout's CMS connection and media.
if [[ -f .env ]]; then
    set -a
    source .env
    set +a
elif [[ -f ../.env && -z "${DATABASE_URL:-}" ]]; then
    set -a
    source ../.env
    set +a
    export MEDIA_DIRECTORY="${MEDIA_DIRECTORY:-$(cd .. && pwd)/var/media}"
    export AUTH_PEPPER_DIRECTORY="${AUTH_PEPPER_DIRECTORY:-$(cd .. && pwd)/var/secrets}"
fi
: "${DATABASE_URL:?Set DATABASE_URL or create example/.env before starting.}"
export AUTH_COOKIE_SECURE=false
export WEBSITE_ORIGIN="http://localhost:${EXAMPLE_PORT:-8889}"

# Initialize/update the local routing snapshot before the first frontend request.
php vendor/bin/vizyon routing:publish
exec php -d upload_max_filesize=100M -d post_max_size=105M -d memory_limit=256M \
    -S "127.0.0.1:${EXAMPLE_PORT:-8889}" -t public public/router.php
