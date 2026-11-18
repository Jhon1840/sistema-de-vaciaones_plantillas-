FROM serversideup/php:8.4-cli AS php-base
WORKDIR /var/www/html

FROM php-base AS dependencies
USER root
COPY composer.json composer.lock ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY routes ./routes
COPY artisan .
COPY resources ./resources
RUN mkdir -p /var/www/html/bootstrap/cache /var/www/html/storage/framework/cache /var/www/html/storage/framework/sessions /var/www/html/storage/framework/views
RUN composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts \
    && php artisan package:discover --ansi

FROM php-base AS wayfinder
USER root
COPY --from=dependencies /var/www/html/vendor ./vendor
COPY composer.json composer.lock ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY routes ./routes
COPY artisan .
RUN mkdir -p /var/www/html/bootstrap/cache /var/www/html/storage/framework/cache /var/www/html/storage/framework/sessions /var/www/html/storage/framework/views && chown -R www-data:www-data /var/www/html/bootstrap/cache /var/www/html/storage
USER www-data
RUN php artisan wayfinder:generate --with-form

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY --from=wayfinder /var/www/html/resources/js/actions ./resources/js/actions
COPY --from=wayfinder /var/www/html/resources/js/routes ./resources/js/routes
COPY --from=wayfinder /var/www/html/resources/js/wayfinder ./resources/js/wayfinder
COPY public ./public
COPY vite.config.ts tsconfig.json components.json ./
ENV SKIP_WAYFINDER_GENERATION=1
RUN npm run build

FROM php-base AS app
COPY --from=dependencies /var/www/html/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY . .
RUN touch .env
USER root
RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
