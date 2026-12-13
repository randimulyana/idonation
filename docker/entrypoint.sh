#!/bin/sh
set -eu

# Allow one-off commands, e.g. `docker run --rm image php artisan about`.
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

export PORT="${PORT:-8080}"

envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/http.d/default.conf

cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
    echo "WARNING: APP_KEY was not set. Generated an ephemeral key; set APP_KEY for stable sessions."
fi

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

if [ "${DB_CONNECTION:-mysql}" = "sqlite" ]; then
    DB_FILE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "$DB_FILE")"
    touch "$DB_FILE"
    chown www-data:www-data "$DB_FILE"
fi

php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    attempts=0

    until php artisan migrate --force; do
        attempts=$((attempts + 1))

        if [ "$attempts" -ge 20 ]; then
            echo "ERROR: database migration failed after ${attempts} attempts."
            exit 1
        fi

        echo "Waiting for the database... retry ${attempts}/20"
        sleep 3
    done
fi

chown -R www-data:www-data storage bootstrap/cache database

exec /usr/bin/supervisord -c /etc/supervisord.conf
