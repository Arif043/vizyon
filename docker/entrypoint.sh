#!/bin/sh
# Roles: web (prepares the project, then Apache), mail-cron, media-worker, or any other command.
set -eu
cd /app
# The project Vizyon serves: the example website. Tests and Composer stay in /app.
site=/app/docker/site

wait_for_database() {
    attempts=0
    until php -r '$u = parse_url(getenv("DATABASE_WRITE_URL"));
        new PDO("mysql:host={$u["host"]};port={$u["port"]};dbname=" . ltrim($u["path"], "/"), $u["user"], $u["pass"]);' >/dev/null 2>&1; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge 60 ]; then echo "Database is not reachable." >&2; exit 1; fi
        sleep 2
    done
}

# Installs only when the lock file differs from what the vendor volume was built from.
install_dependencies() {
    hash=$(sha256sum composer.lock | cut -d' ' -f1)
    if [ -f vendor/autoload.php ] && [ "$(cat vendor/.lock-hash 2>/dev/null || true)" = "$hash" ]; then return; fi
    composer install --no-interaction --no-progress
    echo "$hash" > vendor/.lock-hash
}

case "${1:-web}" in
    web)
        wait_for_database
        install_dependencies
        (cd "$site" && php /app/bin/vizyon migrations migrate --no-interaction --allow-no-migration)
        exec apache2-foreground
        ;;
    mail-cron)
        wait_for_database
        cd "$site"
        while true; do
            php /app/bin/vizyon mail:send || echo "mail:send failed, next run in 60 seconds." >&2
            sleep 60
        done
        ;;
    media-worker)
        wait_for_database
        # One process per pass, so a table prefix chosen at first registration is picked up.
        cd "$site"
        while true; do
            php -d memory_limit=256M /app/bin/vizyon media:worker --once || sleep 10
            sleep 2
        done
        ;;
    *)
        exec "$@"
        ;;
esac
