#!/bin/sh
set -e

# Only the web container prepares the database; the worker waits for it to be healthy.
if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    [ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"
    php artisan migrate --force
    php artisan db:seed --force
fi

exec "$@"
