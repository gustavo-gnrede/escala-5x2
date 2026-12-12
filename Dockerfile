FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd mbstring \
    && rm -rf /var/lib/apt/lists/*

COPY public/ /var/www/html/
COPY app/ /var/www/app/
COPY VERSION /var/www/app/VERSION
RUN mkdir -p /var/www/app/dados \
    && chown -R www-data:www-data /var/www/app/dados \
    && chmod 700 /var/www/app/dados
