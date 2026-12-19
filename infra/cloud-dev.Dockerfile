# syntax=docker/dockerfile:1
FROM php:8.3-apache
RUN --mount=type=secret,id=proxy_ca,required=true apt-get -o Acquire::https::CaInfo=/run/secrets/proxy_ca update && apt-get -o Acquire::https::CaInfo=/run/secrets/proxy_ca install -y --no-install-recommends curl python3 git poppler-utils ghostscript libcurl4-openssl-dev libonig-dev libxml2-dev libzip-dev && docker-php-ext-install -j4 curl dom mbstring pdo_mysql zip && a2enmod rewrite headers && a2dissite 000-default && rm -rf /var/lib/apt/lists/*
COPY infra/apache-test.conf /etc/apache2/sites-available/aivisiory-test.conf
COPY infra/dev-runtime.ini /usr/local/etc/php/conf.d/aivisiory-dev.ini
RUN a2ensite aivisiory-test
WORKDIR /var/www/html
