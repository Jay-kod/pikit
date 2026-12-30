#!/bin/sh
set -eu

PORT="${PORT:-8080}"
PIKIT_RUN_WORKER="${PIKIT_RUN_WORKER:-true}"
PIKIT_RUN_SCHEDULER="${PIKIT_RUN_SCHEDULER:-true}"

rm -f public/hot

# Ensure all required runtime storage and cache directories exist
mkdir -p \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/private/kyc \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Clear any stale cached bootstrap files and rebuild runtime caches
rm -f bootstrap/cache/*.php
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Wait for MySQL and apply pending migrations
MIGRATION_ATTEMPT=0
MAX_MIGRATION_ATTEMPTS=24
until php artisan migrate --force --no-interaction; do
    MIGRATION_ATTEMPT=$((MIGRATION_ATTEMPT + 1))
    if [ "$MIGRATION_ATTEMPT" -ge "$MAX_MIGRATION_ATTEMPTS" ]; then
        echo "Database migration failed after ${MAX_MIGRATION_ATTEMPTS} attempts." >&2
        exit 1
    fi
    echo "Waiting for MySQL (attempt ${MIGRATION_ATTEMPT}/${MAX_MIGRATION_ATTEMPTS})..."
    sleep 5
done

php artisan storage:link --force || true

# Fix ownership & permissions after Railway mounts volumes (pikit-api-volume at storage/app/private)
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R ug+rwX /var/www/html/storage /var/www/html/bootstrap/cache
su -s /bin/sh www-data -c "test -w /var/www/html/storage/app/private"

# Configure Apache to listen on Railway/host PORT (idempotent across container restarts)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

for module in mpm_event mpm_worker; do
    if [ -e "/etc/apache2/mods-enabled/${module}.load" ]; then
        a2dismod "$module"
    fi
done
a2enmod mpm_prefork
apache2ctl configtest

WORKER_PID=""
SCHEDULER_PID=""

cleanup() {
    if [ -n "$WORKER_PID" ]; then
        kill "$WORKER_PID" 2>/dev/null || true
    fi
    if [ -n "$SCHEDULER_PID" ]; then
        kill "$SCHEDULER_PID" 2>/dev/null || true
    fi
}

trap cleanup INT TERM

if [ "$PIKIT_RUN_WORKER" = "true" ]; then
    (
        while true; do
            su -s /bin/sh www-data -c "php artisan queue:work --sleep=1 --tries=3 --backoff=10,30,60 --max-time=3600 --memory=128 --timeout=90" || true
            sleep 2
        done
    ) &
    WORKER_PID=$!
fi

if [ "$PIKIT_RUN_SCHEDULER" = "true" ]; then
    su -s /bin/sh www-data -c "php artisan schedule:work" &
    SCHEDULER_PID=$!
fi

exec apache2-foreground
