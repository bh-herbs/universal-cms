#!/bin/sh
# Installs the CMS on the first start, then prints how to sign in and starts the web server.
set -e

EMAIL=admin@example.com
PASSWORD=password

if [ ! -f storage/app/installed ]; then
    su -s /bin/sh www-data -c "php artisan cms:install --no-interaction \
        --site-name='Universal CMS' --admin-name=Admin --admin-email=$EMAIL --admin-password=$PASSWORD"
fi

cat <<BANNER

  Universal CMS is ready.

    Site:      $APP_URL
    Admin:     $APP_URL/admin
    Email:     $EMAIL
    Password:  $PASSWORD

  This is a local demo. Do not use it in production.

BANNER

exec "$@"
