#!/bin/sh
set -e

# Секрет создаётся один раз и хранится рядом с базой, в томе
if [ -z "$APP_SECRET" ]; then
    if [ ! -s var/data/app_secret ]; then
        php -r 'echo bin2hex(random_bytes(32));' > var/data/app_secret
        chmod 600 var/data/app_secret
    fi
    APP_SECRET="$(cat var/data/app_secret)"
    export APP_SECRET
fi

php bin/console cache:clear --no-interaction
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
chown -R www-data:www-data var

exec docker-php-entrypoint "$@"
