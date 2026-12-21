FROM php:8.4-apache-trixie AS php-base

RUN apt-get update \
    && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev libicu-dev unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pcntl zip intl bcmath \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

FROM php-base AS development

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:24-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

COPY package.json package-lock.json ./
RUN npm ci --no-fund --no-audit

COPY . .
ARG DEV_UID=1000
ARG DEV_GID=1000
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs node_modules/.vite node_modules/.vite-temp \
    && composer dump-autoload --optimize --no-interaction \
    && chown -R "${DEV_UID}:${DEV_GID}" bootstrap/cache storage node_modules/.vite node_modules/.vite-temp

FROM development AS build

RUN VITE_APP_NAME=Reembolsos npm run build \
    && rm -rf node_modules

FROM php-base AS runtime

RUN apt-mark manual libpq5 libzip5 libicu76 \
    && apt-get purge -y --auto-remove autoconf dpkg-dev file g++ gcc libc6-dev \
    linux-libc-dev make pkgconf re2c libpq-dev libzip-dev libicu-dev unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=build /var/www/html /var/www/html
COPY docker/app/initialize.sh /usr/local/bin/initialize-app

RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    vendor/pestphp/pest-plugin-mutate/.temp \
    && chown -R www-data:www-data storage bootstrap/cache vendor/pestphp/pest-plugin-mutate/.temp \
    && ln -s storage/app/private/docker.env .env \
    && chmod +x /usr/local/bin/initialize-app

EXPOSE 80

CMD ["apache2-foreground"]
