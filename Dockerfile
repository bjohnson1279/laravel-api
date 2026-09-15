FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    linux-headers \
    build-base \
    zlib-dev \
    libpq-dev \
    libzip-dev \
    unzip \
    git \
    oniguruma-dev

RUN docker-php-ext-install pdo_pgsql mbstring zip pcntl

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json .
# Note: In a real environment, you would copy composer.lock as well 
# and run `composer install`. For this scaffold, we expect a 
# Laravel framework initialization step.

COPY . .

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
