#!/usr/bin/env sh
set -eu

cd /var/www/html

MODE="${1:-api}"

php artisan config:cache
php artisan route:cache

if [ "$MODE" = "worker" ]; then
    exec php artisan queue:work redis \
        --sleep=3 \
        --tries=3 \
        --timeout=90 \
        --verbose
fi

php artisan migrate --force

exec php -S 0.0.0.0:8080 -t public
