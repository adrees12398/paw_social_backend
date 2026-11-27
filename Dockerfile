FROM php:8.3-cli-alpine

RUN apk add --no-cache \
    git \
    unzip \
    libpq-dev \
    libzip-dev \
    ffmpeg \
    && docker-php-ext-install pdo pdo_pgsql pcntl zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json ./
RUN composer install --no-interaction --prefer-dist --no-scripts || true

COPY . .

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
