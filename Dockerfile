# --- dependencies -------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# --- runtime ------------------------------------------------------------------
FROM php:8.4-cli-bookworm

# poppler-utils: pdftotext for PDF invoices. pcntl: lets the queue worker enforce job timeouts.
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pcntl

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html

RUN php artisan package:discover --ansi \
    && mkdir -p /data \
    && chown -R www-data:www-data /data storage bootstrap/cache

USER www-data
EXPOSE 8000
ENTRYPOINT ["sh", "docker/entrypoint.sh"]
# Good enough for a prototype on an internal network. For production put php-fpm behind Nginx (see README).
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
