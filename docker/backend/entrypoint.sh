#!/usr/bin/env sh
set -eu

cd /var/www/html

mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

APP_KEY_FILE="/var/www/html/storage/app/.app_key"
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s "$APP_KEY_FILE" ]; then
        umask 077
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$APP_KEY_FILE"
        chmod 600 "$APP_KEY_FILE"
    fi
    APP_KEY="$(cat "$APP_KEY_FILE")"
    export APP_KEY
fi

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan config:clear --no-interaction
    php artisan route:clear --no-interaction
    php artisan migrate --force --no-interaction

    if [ "${RUN_SEEDERS:-true}" = "true" ]; then
        TENANT_COUNT="$(php -r '
            $dsn = sprintf(
                "pgsql:host=%s;port=%s;dbname=%s",
                getenv("DB_HOST"),
                getenv("DB_PORT") ?: "5432",
                getenv("DB_DATABASE")
            );
            $pdo = new PDO(
                $dsn,
                getenv("DB_USERNAME"),
                getenv("DB_PASSWORD"),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            echo (int) $pdo->query("SELECT COUNT(*) FROM tenants")->fetchColumn();
        ')"

        if [ "$TENANT_COUNT" = "0" ]; then
            echo "[entrypoint] Empty database detected (0 tenants). Running database seeders..."
            php artisan db:seed --force --no-interaction
        else
            echo "[entrypoint] Database already seeded (${TENANT_COUNT} tenants). Skipping seeders."
        fi
    fi
fi

exec "$@"
