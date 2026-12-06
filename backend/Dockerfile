# syntax=docker/dockerfile:1

# PHP 8.4 y sus extensiones se comparten entre Composer y la ejecución.
FROM php:8.4-cli-bookworm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev \
        libicu-dev \
        libzip-dev \
    && docker-php-ext-install -j$(nproc) pdo_pgsql pgsql intl zip bcmath sockets opcache \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Composer instala solo las dependencias de producción del lock.
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --prefer-dist \
    --no-interaction \
    --no-progress

COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction \
    && composer check-platform-reqs --no-dev

FROM base AS runtime
COPY --from=vendor /app /app
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p storage/app/multimedia storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV PORT=8000
EXPOSE 8000

USER www-data

# El script ejecuta php artisan serve en el puerto interno 8000 por defecto.
ENTRYPOINT ["entrypoint.sh"]
