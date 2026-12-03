#!/bin/sh
# Container start: make sure the uploads volume has its folders and the school logo, then run Apache.
set -e
UP=/var/www/html/uploads
mkdir -p "$UP/students" "$UP/candidates" "$UP/admins" "$UP/school"
if [ ! -f "$UP/school/snugm_logo.png" ]; then
    cp /usr/local/share/snugm-seed/school/snugm_logo.png "$UP/school/snugm_logo.png"
fi
chown -R www-data:www-data "$UP"
exec docker-php-entrypoint "$@"
