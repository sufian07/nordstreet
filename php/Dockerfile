FROM php:8.5-fpm-trixie
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && docker-php-ext-install pdo_mysql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
# A mail server that does not answer should not keep a customer waiting for a minute.
RUN echo 'default_socket_timeout=5' > /usr/local/etc/php/conf.d/app.ini
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/app
