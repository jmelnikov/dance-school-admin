FROM composer:2 AS vendor

WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
# Версию PHP проверяем не здесь, а в итоговом образе: в образе Composer она своя
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-req=php

FROM php:8.6-apache

# mbstring не входит в официальный образ PHP 8.6. Регулярные выражения mb_ereg не нужны
RUN docker-php-ext-configure mbstring --disable-mbregex \
    && docker-php-ext-install mbstring \
    && a2enmod headers

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
COPY . .
COPY --from=vendor /app/vendor ./vendor

ENV APP_ENV=prod
RUN export COMPOSER_ALLOW_SUPERUSER=1 \
    && composer check-platform-reqs --no-dev \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && chmod +x /usr/local/bin/app-entrypoint \
    && mkdir -p var/data

ENTRYPOINT ["app-entrypoint"]
CMD ["apache2-foreground"]
