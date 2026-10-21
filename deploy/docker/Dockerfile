FROM composer:2 AS composer
FROM node:24-bookworm-slim AS styles
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY resources/css ./resources/css
COPY bin/build-css.mjs ./bin/build-css.mjs
RUN npm run build:css

FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip ffmpeg libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql opcache pcntl \
    && a2enmod rewrite headers \
    && apt-get clean

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /opt/vizyon
COPY composer.json composer.lock ./
COPY src ./src
COPY config ./config
COPY migrations ./migrations
COPY templates ./templates
COPY public/assets ./public/assets
COPY --from=styles /build/public/assets/css ./public/assets/css
COPY bin ./bin
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY deploy/docker/site /app/site
COPY deploy/docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/docker/php.ini /usr/local/etc/php/conf.d/vizyon.ini
WORKDIR /app/site
RUN php /opt/vizyon/bin/vizyon assets \
    && mkdir -p var \
    && chown -R www-data:www-data var \
    && chmod 700 var
