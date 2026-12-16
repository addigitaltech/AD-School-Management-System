#!/usr/bin/env sh
set -eu

# When a command is supplied (Render pre-deploy step, queue worker, scheduler), run it instead of starting the web server.
if [ "$#" -gt 0 ]; then
    cd /var/www/html
    exec "$@"
fi

PORT="${PORT:-80}"
case "$PORT" in
    ''|*[!0-9]*)
        echo "PORT must be a numeric TCP port; received: $PORT" >&2
        exit 1
        ;;
esac

printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /var/www/html
# Refuse to start with an unsafe production configuration (debug on, no app key).
php artisan school:preflight

if [ "${RUN_MIGRATIONS_ON_BOOT:-true}" = "true" ]; then
    php artisan migrate --force
else
    echo "RUN_MIGRATIONS_ON_BOOT=false: skipping migrations here; they run in the pre-deploy step."
fi

if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    php artisan storage:link
fi

php artisan school:init

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
