#!/bin/sh
set -e

PORT="${PORT:-80}"

# Bind Apache to the port expected by Vercel Container Functions (defaults to 80)
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"

mkdir -p /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

php artisan package:discover --ansi >/dev/null 2>&1 || true

# Use Neon Postgres / external DB when connected; otherwise initialize ephemeral /tmp SQLite so first deploy works immediately
if [ -n "${DATABASE_URL:-}" ] || [ -n "${POSTGRES_URL:-}" ] || [ -n "${PGHOST:-}" ] || [ -n "${DB_HOST:-}" ]; then
    export SESSION_DRIVER="${SESSION_DRIVER:-database}"
    export CACHE_STORE="${CACHE_STORE:-database}"
    php artisan migrate --force >/dev/null 2>&1 || true
    php artisan db:seed --force >/dev/null 2>&1 || true
else
    touch /tmp/kabutech.sqlite
    chmod 666 /tmp/kabutech.sqlite
    export DB_CONNECTION="sqlite"
    export DB_DATABASE="/tmp/kabutech.sqlite"
    export SESSION_DRIVER="cookie"
    export CACHE_STORE="database"
    php artisan migrate --force >/dev/null 2>&1 || true
    php artisan db:seed --force >/dev/null 2>&1 || true
fi

exec apache2-foreground
