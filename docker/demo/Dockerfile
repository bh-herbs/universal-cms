FROM php:8.4-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
 && docker-php-ext-install -j"$(nproc)" intl zip \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite \
 && sed -i 's#/var/www/html#/var/www/html/public#' /etc/apache2/sites-available/000-default.conf \
 && echo 'ServerName localhost' > /etc/apache2/conf-enabled/server-name.conf \
 && printf 'upload_max_filesize=32M\npost_max_size=32M\nmemory_limit=256M\n' > "$PHP_INI_DIR/conf.d/cms.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Dependencies are a separate layer: changing the CMS code does not download them again.
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --optimize --no-dev --no-interaction \
 && chown -R www-data:www-data . \
 && chmod +x docker/demo/entrypoint.sh

ENTRYPOINT ["docker/demo/entrypoint.sh"]
CMD ["apache2-foreground"]
