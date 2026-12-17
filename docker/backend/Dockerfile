# syntax=docker/dockerfile:1

FROM php:8.4-fpm-alpine AS ext-builder

RUN apk add --no-cache \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        oniguruma-dev \
        postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        mbstring \
        pdo_pgsql \
        pgsql \
        zip \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis

FROM composer:2.8 AS vendor

WORKDIR /app

COPY backend/composer.json backend/composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

COPY backend/ ./
RUN composer dump-autoload \
    --optimize \
    --no-dev \
    --classmap-authoritative \
    --no-scripts

FROM php:8.4-fpm-alpine AS runtime

RUN apk add --no-cache \
    icu-libs \
    libzip \
    oniguruma \
    libpq \
    fcgi

COPY --from=ext-builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=ext-builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

COPY docker/backend/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/backend/zz-app.conf /usr/local/etc/php-fpm.d/zzz-app.conf

RUN addgroup -g 1000 -S appuser \
    && adduser -u 1000 -S -G appuser -h /var/www/html -s /sbin/nologin appuser

WORKDIR /var/www/html

COPY --from=vendor --chown=appuser:appuser /app /var/www/html

RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && rm -f bootstrap/cache/*.php \
    && chown -R appuser:appuser storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/backend/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod 755 /usr/local/bin/entrypoint.sh

USER appuser

RUN php artisan package:discover --ansi --no-interaction

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm", "-F"]
