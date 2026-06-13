ARG ROADRUNNER_VERSION=2025.1.14
FROM ghcr.io/roadrunner-server/roadrunner:${ROADRUNNER_VERSION} AS roadrunner

FROM php:8.5-cli-bookworm AS base

RUN sed -i -e 's|http://deb.debian.org|https://deb.debian.org|g' \
        -e 's|http://security.debian.org|https://security.debian.org|g' \
        /etc/apt/sources.list /etc/apt/sources.list.d/debian.sources 2>/dev/null || true \
    && apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpq-dev \
    libzip-dev \
    libicu-dev \
    $PHPIZE_DEPS \
    && docker-php-ext-install \
        pdo_pgsql \
        pcntl \
        bcmath \
        sockets \
        intl \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY docker/php/conf.d/ /usr/local/etc/php/conf.d/

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

COPY . .

RUN rm -rf tests phpunit.xml \
    && composer install --no-dev --optimize-autoloader --classmap-authoritative \
    && chown -R www-data:www-data /var/www/html

COPY --from=roadrunner --chown=www-data:www-data /usr/bin/rr /var/www/html/rr
COPY docker/roadrunner/.rr.yaml /var/www/html/.rr.yaml
RUN chmod +x rr \
    && chown www-data:www-data .rr.yaml

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

USER www-data

EXPOSE 8000

ENTRYPOINT ["entrypoint"]
CMD ["php", "artisan", "octane:start", "--server=roadrunner", "--host=0.0.0.0", "--port=8000", "--workers=auto", "--max-requests=1000", "--rr-config=.rr.yaml"]

FROM base AS test

USER root

COPY tests ./tests
COPY phpunit.xml ./phpunit.xml
COPY .env.example ./.env

RUN composer install --optimize-autoloader \
    && mkdir -p vendor/pestphp/pest/.temp \
    && chown -R www-data:www-data /var/www/html

USER www-data
