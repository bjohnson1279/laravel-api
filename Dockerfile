FROM php:8.3-cli-alpine
RUN --mount=type=cache,target=/var/cache/apk apk add --cache-dir /var/cache/apk \
    libpq-dev libzip-dev oniguruma-dev libxml2-dev curl-dev sqlite-dev $PHPIZE_DEPS \
    && crm_extensions="$(php -r '$required = ["pdo_pgsql","pdo_sqlite","mbstring","zip","pcntl","dom","xml","xmlwriter","curl"]; echo implode(" ", array_filter($required, fn($name) => !extension_loaded($name)));')" \
    && if [ -n "$crm_extensions" ]; then docker-php-ext-install -j2 $crm_extensions; fi
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock* ./
RUN --mount=type=cache,target=/tmp/composer-cache COMPOSER_CACHE_DIR=/tmp/composer-cache COMPOSER_IPRESOLVE=4 composer install --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --optimize --no-scripts \
    && php artisan package:discover
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
