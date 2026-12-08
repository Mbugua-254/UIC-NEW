#!/bin/sh
set -eu

mkdir -p /var/www/html/assets/uploads
chown www-data:www-data /var/www/html/assets/uploads

exec apache2-foreground
