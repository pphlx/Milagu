#!/bin/sh
set -eu

mkdir -p /var/www/html/site/storage /var/www/html/site/uploads /var/www/html/releases
chown -R www-data:www-data /var/www/html/site /var/www/html/releases

exec "$@"
