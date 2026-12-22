FROM php:8.5.12-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/backend/apache.conf /etc/apache2/conf-enabled/zz-examhub.conf

WORKDIR /var/www/html
COPY examhub-backend/packages ./packages
COPY examhub-backend/services/assessment ./services/assessment

RUN sed -i 's|/var/www/html|/var/www/html/services/assessment/public|g' /etc/apache2/sites-available/000-default.conf /etc/apache2/conf-enabled/zz-examhub.conf

ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install \
    --working-dir=/var/www/html/services/assessment \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-progress

HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 \
    CMD curl -fsS http://localhost/health || exit 1

EXPOSE 80
