#!/bin/sh
set -e

cd /var/www/html

# Ensure writable runtime directories before migrations/caching
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache storage/logs bootstrap/cache

# Wait for database port if DB_HOST is set (useful when DB boots alongside app)
if [ -n "$DB_HOST" ] && [ "$DB_CONNECTION" != "sqlite" ]; then
    DB_PORT_VAL="${DB_PORT:-3306}"
    echo "Waiting for database at ${DB_HOST}:${DB_PORT_VAL}..."
    TRIES=0
    until nc -z "$DB_HOST" "$DB_PORT_VAL" 2>/dev/null; do
        TRIES=$((TRIES + 1))
        if [ "$TRIES" -ge 30 ]; then
            echo "Database not reachable after 30 tries, continuing anyway..."
            break
        fi
        sleep 2
    done
fi

# Run migrations safely & warm production caches
php artisan migrate --force --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Re-apply ownership after root-run artisan cache commands so www-data can write views/logs cleanly
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

exec /usr/bin/supervisord -c /etc/supervisord.conf
