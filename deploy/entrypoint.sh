#!/bin/sh
set -e

cd /var/www/html

ROLE="${1:-web}"

# Writable directories and the SQLite database file (path can be overridden via
# DB_DATABASE; docker-compose points it at the persistent /var/lib/postpilot volume).
DB_FILE="${DB_DATABASE:-/var/lib/postpilot/database.sqlite}"
mkdir -p "$(dirname "$DB_FILE")" database storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
if [ ! -f "$DB_FILE" ]; then
    touch "$DB_FILE"
fi
chown -R www-data:www-data storage bootstrap/cache database "$(dirname "$DB_FILE")" 2>/dev/null || true

wait_for_migrations() {
    i=0
    until php artisan migrate:status --no-interaction >/dev/null 2>&1 || [ "$i" -ge 30 ]; do
        i=$((i + 1))
        sleep 2
    done
}

case "$ROLE" in
    web)
        # Run pending migrations, then serve the Laravel app.
        php artisan migrate --force --no-interaction
        exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
        ;;
    worker)
        # Wait briefly for the web container to finish migrating.
        wait_for_migrations
        exec php artisan queue:work database \
            --sleep=1 \
            --tries=3 \
            --backoff=30 \
            --max-time=3600 \
            --memory=256 \
            --no-interaction
        ;;
    scheduler)
        wait_for_migrations
        while true; do
            php artisan schedule:run --no-interaction || true
            sleep 60
        done
        ;;
    *)
        exec "$@"
        ;;
esac
