# =============================================================
# Dockerfile — Metallica Marcon
# Multi-stage: composer → node → PHP 8.4 Apache
# =============================================================

# ── Stage 1: Composer (must run before Node for Ziggy) ──────
FROM composer:2 AS composer-builder
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --optimize-autoloader \
    --no-scripts \
    --no-interaction \
    --prefer-dist \
    --ignore-platform-reqs
COPY . .
RUN mkdir -p bootstrap/cache && composer dump-autoload \
    --optimize \
    --classmap-authoritative \
    --ignore-platform-reqs

# ── Stage 2: Node (copies vendor/ for Ziggy resolution) ─────
FROM node:20-alpine AS node-builder
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
COPY --from=composer-builder /app/vendor ./vendor
RUN npm run build

# ── Stage 3: PHP 8.4 Apache — runtime image ─────────────────
# Exact patch pinned on purpose: a floating tag plus a cached base image let
# production drift below security fixes (PHP2Shell, 2026-11). Bump it for each
# PHP security release; Laravel 11 supports PHP up to 8.4.
FROM php:8.4.27-apache

# System deps
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libwebp-dev \
    libzip-dev \
    libexif-dev \
    zip \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# PHP extensions
RUN docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        gd \
        zip \
        exif \
        opcache \
        pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis

# Opcache tuning
RUN echo "opcache.enable=1" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.memory_consumption=128" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.max_accelerated_files=10000" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.validate_timestamps=0" >> /usr/local/etc/php/conf.d/opcache.ini

# Do not advertise the exact PHP version (X-Powered-By)
RUN echo "expose_php=Off" > /usr/local/etc/php/conf.d/zz-hardening.ini

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Virtual host
COPY docker/apache/vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

# Copy application
COPY --from=composer-builder /app/vendor ./vendor
COPY --from=node-builder /app/public/build ./public/build
COPY . .

# Permissions (mkdir -p: git non traccia directory vuote).
# public/storage -> storage/app/public is what `artisan storage:link` makes:
# created here because public/ is root-owned and artisan runs as www-data,
# and in the image it survives container recreation.
RUN mkdir -p bootstrap/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache/data \
        storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && ln -sfn /var/www/html/storage/app/public public/storage

# Release identity, passed by deploy.sh and served by GET /version. Last in
# the file so a new release does not invalidate the cached layers above.
ARG APP_RELEASE=unknown
ARG APP_COMMIT=unknown
ARG APP_BUILT_AT=
ENV APP_RELEASE=${APP_RELEASE} \
    APP_COMMIT=${APP_COMMIT} \
    APP_BUILT_AT=${APP_BUILT_AT}

EXPOSE 80
