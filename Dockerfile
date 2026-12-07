# The production image (docs/DEPLOY.md): one image runs the release step, the web server, the
# queue worker and the scheduler, each chosen by docker/start. PHP comes from the same packages
# as Sail's runtime (vendor/laravel/sail/runtimes/8.5), so production runs the PHP build that
# development and the tests run; tests/Unit/Deploy keeps the versions in step.

ARG UBUNTU_VERSION=24.04
ARG PHP_VERSION=8.5
ARG NODE_VERSION=24
ARG POSTGRES_VERSION=18

# PHP and the extensions the app needs (composer check-platform-reqs --no-dev), on Ubuntu with
# its security updates. exif, pcntl and opcache are part of PHP's own packages. Imagick must
# read and write JPEG, PNG and WebP: photos are cleaned and resized with it (ADR 0007).
FROM ubuntu:${UBUNTU_VERSION} AS php
ARG PHP_VERSION
ENV DEBIAN_FRONTEND=noninteractive TZ=UTC LANG=C.UTF-8
RUN apt-get update \
    && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg unzip \
    && curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
    && dpkg -i /tmp/debsuryorg-archive-keyring.deb \
    && echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ noble main" > /etc/apt/sources.list.d/php.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        php${PHP_VERSION}-cli \
        php${PHP_VERSION}-fpm \
        php${PHP_VERSION}-pgsql \
        php${PHP_VERSION}-redis \
        php${PHP_VERSION}-imagick \
        php${PHP_VERSION}-curl \
        php${PHP_VERSION}-mbstring \
        php${PHP_VERSION}-xml \
        php${PHP_VERSION}-zip \
        php${PHP_VERSION}-bcmath \
        php${PHP_VERSION}-intl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*
RUN php -r 'foreach (["pdo_pgsql", "redis", "imagick", "exif", "intl", "pcntl", "bcmath", "Zend OPcache"] as $e) { if (! extension_loaded($e)) { fwrite(STDERR, "PHP lacks {$e}.\n"); exit(1); } } $formats = Imagick::queryFormats(); foreach (["JPEG", "PNG", "WEBP"] as $f) { if (! in_array($f, $formats, true)) { fwrite(STDERR, "Imagick cannot handle {$f}.\n"); exit(1); } }'
COPY docker/php.ini /etc/php/${PHP_VERSION}/cli/conf.d/99-awez.ini
COPY docker/php.ini /etc/php/${PHP_VERSION}/fpm/conf.d/99-awez.ini
WORKDIR /var/www/html

# PHP packages without the development ones, the autoloader, the discovered packages and
# Filament's published assets (composer's post-autoload-dump scripts).
FROM php AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev \
    && php artisan storage:link

# The admin panel's theme and its font (Vite and Tailwind; public/build).
FROM php AS assets
ARG NODE_VERSION
RUN curl -fsSL https://deb.nodesource.com/setup_${NODE_VERSION}.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /var/www/html ./
RUN npm run build

# The runtime: Nginx and PHP-FPM under supervisord for the web, or one artisan process. The code
# belongs to root and is read-only for www-data, which writes only storage and the caches. The
# nightly backup and the restore drill need pg_dump and pg_restore of the server's major
# version, from PostgreSQL's own packages as Sail installs them.
FROM php AS app
ARG PHP_VERSION
ARG POSTGRES_VERSION
ENV PHP_FPM_MAX_CHILDREN=12
RUN curl -fsSL --retry 3 --retry-all-errors https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /usr/share/keyrings/pgdg.gpg \
    && echo "deb [signed-by=/usr/share/keyrings/pgdg.gpg] https://apt.postgresql.org/pub/repos/apt noble-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor postgresql-client-${POSTGRES_VERSION} \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/* /etc/php/${PHP_VERSION}/fpm/pool.d/*
COPY docker/php-fpm.conf /etc/php/${PHP_VERSION}/fpm/php-fpm.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/supervisord.conf
COPY docker/start /usr/local/bin/start
COPY --from=vendor /var/www/html ./
COPY --from=assets /var/www/html/public/build ./public/build
RUN mkdir -p storage/backups storage/app/public storage/app/private \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/start
# The commit the image was built from (the deploy workflow), named by /up and sent to Sentry as
# the release; last, so a new commit changes no layer above it.
ARG APP_REVISION=""
ENV APP_REVISION=${APP_REVISION}
# `php artisan tinker` keeps its history here: the home of www-data is not writable.
ENV XDG_CONFIG_HOME=/tmp/.config
USER www-data
EXPOSE 8080
ENTRYPOINT ["start"]
CMD ["web"]
