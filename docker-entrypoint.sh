#!/bin/sh
set -eu

PORT="${PORT:-8080}"

sed -i "s/Listen [0-9]\+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]\+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/logs \
    /var/www/html/storage/app/public

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY belum diatur di Environment Variables." >&2
    exit 1
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    if [ "$DB_PATH" != ":memory:" ] && [ ! -f "$DB_PATH" ]; then
        mkdir -p "$(dirname "$DB_PATH")"
        touch "$DB_PATH"
    fi
fi

php artisan storage:link --force || true
php artisan config:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

attempt=1
until php artisan migrate --force; do
    if [ "$attempt" -ge 5 ]; then
        echo "ERROR: php artisan migrate --force gagal setelah ${attempt} percobaan." >&2
        exit 1
    fi
    echo "Database belum siap, mencoba migrasi ulang (${attempt}/5)..." >&2
    attempt=$((attempt + 1))
    sleep 3
done

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    if [ "$DB_PATH" != ":memory:" ] && [ -f "$DB_PATH" ]; then
        chown www-data:www-data "$DB_PATH"
    fi
fi

exec apache2-foreground
