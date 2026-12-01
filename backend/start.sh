#!/usr/bin/env bash
set -e

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
  mkdir -p /app/database
  touch /app/database/database.sqlite
fi

php artisan config:clear
php artisan migrate --force
php artisan db:seed --force

php artisan queue:work --tries=3 --sleep=1 &

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
