# Base stage with PHP 8.2 and required extensions
FROM php:8.2-fpm-alpine AS base

# Install system dependencies
RUN apk add --no-cache \
    git \
    curl \
    zip \
    unzip \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    linux-headers

# Install PHP extensions required by composer.json
RUN docker-php-ext-install \
    zip \
    intl \
    opcache

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Development stage with Xdebug
FROM base AS development

# Install Xdebug
RUN apk add --no-cache $PHPIZE_DEPS \
    && pecl install xdebug-3.3.0 \
    && docker-php-ext-enable xdebug

# Create Xdebug configuration directory
RUN mkdir -p /usr/local/etc/php/conf.d

# Copy PHP configuration
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini

WORKDIR /var/www

# Set proper permissions
RUN chown -R www-data:www-data /var/www

USER www-data

# Production stage (optimized, no Xdebug)
FROM base AS production

# Copy PHP production configuration
COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/custom.ini

WORKDIR /var/www

# Copy application files
COPY --chown=www-data:www-data . /var/www

# Install production dependencies
RUN composer install --no-dev --optimize-autoloader --no-interaction

USER www-data

EXPOSE 9000

CMD ["php-fpm"]