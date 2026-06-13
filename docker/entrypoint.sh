#!/bin/sh
set -e

APP_KEY_FILE="/var/www/html/storage/framework/app-key"
BOOTSTRAP_MARKER="/var/www/html/storage/framework/bootstrap-complete"

if [ -n "${DB_HOST}" ]; then
    echo "Waiting for PostgreSQL..."
    until php -r "
        try {
            new PDO(
                'pgsql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: '5432') . ';dbname=' . getenv('DB_DATABASE'),
                getenv('DB_USERNAME'),
                getenv('DB_PASSWORD')
            );
            exit(0);
        } catch (Throwable \$e) {
            exit(1);
        }
    "; do
        sleep 1
    done
fi

mkdir -p "$(dirname "${APP_KEY_FILE}")"

if [ -n "${APP_KEY}" ]; then
    printf '%s' "${APP_KEY}" > "${APP_KEY_FILE}"
elif [ -f "${APP_KEY_FILE}" ]; then
    APP_KEY="$(cat "${APP_KEY_FILE}")"
    export APP_KEY
elif [ "${RUN_MIGRATIONS}" = "true" ]; then
    APP_KEY="$(php artisan key:generate --show --no-interaction)"
    export APP_KEY
    printf '%s' "${APP_KEY}" > "${APP_KEY_FILE}"
    echo "Generated shared APP_KEY for containers."
else
    echo "Waiting for shared APP_KEY..."
    i=0
    while [ ! -f "${APP_KEY_FILE}" ]; do
        i=$((i + 1))
        if [ "${i}" -ge 60 ]; then
            echo "Timed out waiting for shared APP_KEY."
            exit 1
        fi
        sleep 1
    done
    APP_KEY="$(cat "${APP_KEY_FILE}")"
    export APP_KEY
fi

if [ "${RUN_MIGRATIONS}" = "true" ]; then
    php artisan migrate --force

    if [ ! -f "${BOOTSTRAP_MARKER}" ]; then
        if [ "$(php -r "
        require 'vendor/autoload.php';
        \$app = require 'bootstrap/app.php';
        \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo (int) \$app->get('db')->table('subscribers')->exists();
    ")" = "0" ]; then
            echo "Seeding database..."
            php artisan db:seed --force
        fi

        mkdir -p resources/views
        php artisan optimize
        touch "${BOOTSTRAP_MARKER}"
        echo "Bootstrap complete."
    else
        echo "Bootstrap already complete, skipped seed/optimize."
    fi
fi

exec "$@"
