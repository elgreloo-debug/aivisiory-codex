FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl libcurl4-openssl-dev libonig-dev libxml2-dev libzip-dev python3 \
    && docker-php-ext-install curl dom mbstring pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html
CMD ["bash", "scripts/run_mysql_integration_container.sh"]
