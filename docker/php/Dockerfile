FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    git \
    icu-dev \
    libpq-dev \
    libzip-dev \
    unzip \
    && docker-php-ext-install -j$(nproc) \
    intl \
    opcache \
    pdo_pgsql \
    zip

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

COPY docker/php/php.ini /usr/local/etc/php/conf.d/classpulse.ini

WORKDIR /var/www/html
