FROM php:8.5.12-cli

RUN docker-php-ext-install pdo_mysql

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY examhub-backend/packages ./packages
COPY examhub-backend/database ./database
COPY examhub-backend/scripts ./scripts

ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install \
    --working-dir=/var/www/html/packages/shared-kernel \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-progress

CMD ["php", "-v"]
