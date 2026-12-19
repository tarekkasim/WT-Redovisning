# Standalone, disposable preview only. Never a production image.
FROM php:8.4-apache-trixie AS php-build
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

FROM php-build AS preview
COPY --from=assets /app/public/build /app/public/build
RUN apt-get update && apt-get install -y --no-install-recommends postgresql-17 postgresql-contrib apache2-utils \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --system --no-create-home --shell /usr/sbin/nologin nonox_owner \
    && a2enmod rewrite headers auth_basic authn_file \
    && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && cp deploy/render-preview/preview.conf /etc/apache2/sites-available/000-default.conf \
    && chown -R www-data:www-data storage \
    && chmod -R go-w app bootstrap config database deploy public resources routes vendor \
    && chmod 0755 deploy/render-preview/start.sh \
    && printf 'StartServers 1\nMinSpareServers 1\nMaxSpareServers 2\nMaxRequestWorkers 2\nMaxConnectionsPerChild 100\n' > /etc/apache2/mods-available/mpm_prefork.conf \
    && printf 'memory_limit=192M\nmax_execution_time=120\n' > /usr/local/etc/php/conf.d/wt-preview.ini
ENV APP_ENV=staging APP_DEBUG=false LOG_CHANNEL=stderr
EXPOSE 10000
CMD ["/app/deploy/render-preview/start.sh"]
