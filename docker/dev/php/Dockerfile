ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-fpm-alpine

# System dependencies
RUN apk add --no-cache \
    bash \
    curl \
    git \
    zip \
    unzip \
    ffmpeg \
    icu-data-full

# PHP extension installer
COPY --from=mlocati/php-extension-installer:2.12.3 \
    /usr/bin/install-php-extensions \
    /usr/local/bin/

# PHP extensions
RUN install-php-extensions \
    bcmath \
    calendar \
    exif \
    gd \
    intl \
    mysqli \
    pdo_mysql \
    zip \
    sockets \
    pcntl \
    opcache \
    redis \
    memcached \
    amqp \
    xdebug

# XDebug
RUN mkdir -p /tmp/xdebug && \
    chown www-data:www-data /tmp/xdebug

# Composer
COPY --from=composer:2 \
    /usr/bin/composer \
    /usr/local/bin/composer

# PHP configuration
COPY opcache.ini /usr/local/etc/php/conf.d/10-opcache.ini

WORKDIR /var/www/palitra