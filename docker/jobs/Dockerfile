FROM php:8.5.12-cli

RUN docker-php-ext-install pdo_mysql \
    && apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-venv \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY examhub-backend/packages ./packages
COPY examhub-backend/database ./database
COPY examhub-backend/scripts ./scripts
COPY examhub-backend/psychometrics-worker ./psychometrics-worker
COPY examhub-backend/services/analytics ./services/analytics

RUN python3 -m venv /opt/examhub-psychometrics \
    && /opt/examhub-psychometrics/bin/pip install --no-cache-dir \
        -r /var/www/html/psychometrics-worker/requirements.txt \
    && /opt/examhub-psychometrics/bin/python -c "import numpy, scipy; print(numpy.__version__, scipy.__version__)" \
    && /opt/examhub-psychometrics/bin/python -m unittest discover \
        -s /var/www/html/psychometrics-worker/tests -v

ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install \
    --working-dir=/var/www/html/packages/shared-kernel \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-progress

RUN composer install \
    --working-dir=/var/www/html/services/analytics \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-progress

ENV PATH="/opt/examhub-psychometrics/bin:${PATH}"

CMD ["php", "-v"]
