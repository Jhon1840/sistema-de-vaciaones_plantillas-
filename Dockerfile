FROM docker.io/serversideup/php:8.4-cli AS php-base
USER root
RUN install-php-extensions intl pdo_pgsql zip
WORKDIR /var/www/html

FROM php-base AS app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --no-interaction --optimize \
    && php artisan filament:assets \
    && touch .env \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
