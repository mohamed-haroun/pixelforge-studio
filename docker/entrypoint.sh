#!/bin/sh
set -e

# Render (and most PaaS) inject the port the proxy expects us to listen on.
PORT="${PORT:-80}"
sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf
sed -ri "s/^ServerName .*/ServerName localhost/" /etc/apache2/apache2.conf || true

php artisan config:clear
php artisan migrate --force
php artisan db:seed --force || true
php artisan config:cache
php artisan route:cache

exec "$@"
