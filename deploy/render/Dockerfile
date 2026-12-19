# Isolated synthetic-data staging image. Not a production deployment.
FROM php:8.4-apache-bookworm AS php-build
RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates git unzip libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 pdo_pgsql intl zip gd bcmath mbstring opcache \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && composer check-platform-reqs --no-dev

FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY --from=php-build /app /app
RUN npm ci && npm run build

FROM php-build AS stage
COPY --from=assets /app/public/build /app/public/build
RUN a2enmod rewrite headers \
    && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && cp deploy/render/stage.conf /etc/apache2/sites-available/000-default.conf \
    && chown -R www-data:www-data storage \
    && chmod -R go-w app bootstrap config database deploy public resources routes vendor \
    && chmod 0755 deploy/render/start-stage.sh
ENV APP_DEBUG=false APP_ENV=staging LOG_CHANNEL=stderr PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt
EXPOSE 10000
CMD ["/app/deploy/render/start-stage.sh"]
