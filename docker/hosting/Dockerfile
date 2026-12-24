# A copy of a cheap cPanel account: Apache with .htaccess, PHP as a module, small limits, no shell functions.
FROM php:8.4-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev unzip \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" intl zip pdo_mysql gd exif \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers \
 && rm /etc/apache2/sites-enabled/000-default.conf

# For the site behind a proxy in sites.conf.
RUN a2enmod proxy proxy_http deflate

COPY php.ini /usr/local/etc/php/conf.d/hosting.ini
COPY memory.php /opt/memory.php
COPY sites.conf /etc/apache2/sites-enabled/sites.conf
