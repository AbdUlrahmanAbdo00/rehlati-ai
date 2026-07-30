# syntax=docker/dockerfile:1.7

FROM composer:2.8 AS composer-binary

FROM php:8.2-fpm-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl \
        libonig-dev \
        libpq-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        zip \
    && rm -rf /var/lib/apt/lists/*

FROM php-base AS composer

COPY --from=composer-binary /usr/bin/composer /usr/bin/composer

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        openssh-client \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY composer.json composer.lock ./
ARG COMPOSER_INSTALL_FLAGS="--no-interaction --prefer-dist"
RUN composer install ${COMPOSER_INSTALL_FLAGS} --no-scripts

COPY . .
RUN composer dump-autoload --optimize

FROM php-base AS runtime

WORKDIR /var/www/html
ENV HOME=/tmp

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-rehlati.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY --from=composer --chown=www-data:www-data /app /var/www/html

RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
