# UstaMebel prod tasviri: app / worker / scheduler bir xil tasvirdan, faqat buyruq farq qiladi.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npx vite build

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache icu-libs libpq libzip freetype libpng libjpeg-turbo libwebp \
    && apk add --no-cache --virtual .build icu-dev libpq-dev libzip-dev freetype-dev libpng-dev libjpeg-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip gd exif bcmath pcntl opcache \
    && apk del .build
COPY deploy/php.ini /usr/local/etc/php/conf.d/ustamebel.ini
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
# storage/ tasvirga kirmaydi (.dockerignore): bo‘sh papkalar shu yerda ochiladi, hajm (volume) shulardan to‘ladi
RUN mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi && chown -R www-data:www-data storage bootstrap/cache
USER www-data
CMD ["php-fpm"]

# nginx tasviri: statik fayllar (public/) o‘zida, PHP so‘rovlari app:9000 ga
FROM nginx:1.27-alpine AS web
COPY --from=app /var/www/html/public /var/www/html/public
# /storage/... (portfolio rasmlari) app bilan umumiy hajmdan: faqat storage/app/public ochiladi (NEW-004)
RUN ln -sfn ../storage/app/public /var/www/html/public/storage
COPY deploy/nginx.conf /etc/nginx/conf.d/default.conf
