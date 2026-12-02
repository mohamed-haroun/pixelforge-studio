#!/bin/sh
set -e

php artisan config:clear
php artisan migrate --force
php artisan db:seed --force || true
php artisan config:cache
php artisan route:cache

exec "$@"
