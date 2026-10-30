FROM php:8.3-apache

COPY infra/apache-test.conf /etc/apache2/sites-available/aivisiory-test.conf

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl libcurl4-openssl-dev libonig-dev libxml2-dev libzip-dev \
    && docker-php-ext-install curl dom mbstring pdo_mysql zip \
    && a2enmod rewrite headers \
    && a2dissite 000-default \
    && a2ensite aivisiory-test \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html
