# Anysio PMS: PHP + Apache (HTTPS) for local development only.
# PHP_VERSION comes from compose.yaml / .env and should match the live cPanel server.
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-apache

# install-php-extensions picks the right system libraries for each PHP version.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql bcmath intl zip gd exif gmp pcntl opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends unzip git ca-certificates \
    && a2enmod rewrite ssl headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Trust the local mkcert CA, so server-side calls to https://anysio-hub.local verify.
COPY docker/certs/mkcert-rootCA.crt /usr/local/share/ca-certificates/mkcert-rootCA.crt
RUN update-ca-certificates

COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-anysio.ini
COPY docker/app/vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
