# Stage 1: Build Vite + Tailwind CSS v4 assets
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
RUN npm ci --ignore-scripts && npm run build

# Stage 2: Production PHP 8.3 FPM + Nginx + Supervisor
FROM php:8.3-fpm-alpine

# Install system dependencies, Nginx, Supervisor, and PHP extensions
RUN apk add --no-cache \
    nginx \
    supervisor \
    netcat-openbsd \
    icu-dev \
    oniguruma-dev \
    libpq-dev \
    git \
    unzip \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        bcmath \
        intl \
        opcache \
        pcntl

# Install Composer binary from official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy application source
COPY . .

# Copy built Vite assets from Stage 1
COPY --from=assets /app/public/build ./public/build

# Install production PHP dependencies cleanly
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist \
    && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache storage/logs bootstrap/cache /run/nginx \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Copy container runtime configuration
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-curanutra.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# Normalize line endings (Windows CRLF safe) and make executable
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD wget -q --spider http://127.0.0.1/up || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
