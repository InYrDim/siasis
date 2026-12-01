FROM php:8.4-fpm

# unzip dipakai Composer untuk mengekstrak paket
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY uploads.ini /usr/local/etc/php/conf.d/uploads.ini

# Dependensi dipasang di /var/www/vendor karena /var/www/html ditimpa bind mount ./src
WORKDIR /var/www
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress

WORKDIR /var/www/html
