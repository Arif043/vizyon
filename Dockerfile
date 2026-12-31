# Image for local development and tests only, not for production.
# Apache like the production setup, so public/.htaccess applies and requests run in parallel.
FROM composer:2 AS composer

FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg unzip libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql pcntl zip \
    && rm -rf /var/lib/apt/lists/*

# fileinfo, pdo, pdo_sqlite, session and mbstring are already part of the base image.
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-vizyon.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
# Port 8080 lets Apache run without root.
RUN sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && a2enmod rewrite headers

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/vizyon-entrypoint

# Empty named volumes take over this ownership.
RUN mkdir -p /app/var /app/vendor /app/docker/site/var && chown -R www-data:www-data /app

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
USER www-data
EXPOSE 8080
ENTRYPOINT ["vizyon-entrypoint"]
CMD ["web"]
