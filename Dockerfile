# Dockerfile for PHP + Apache
FROM php:8.2-apache

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# ติดตั้ง dependency sqlite3 ก่อนติดตั้ง pdo_sqlite
RUN apt-get update && apt-get install -y libsqlite3-dev

# Install PHP extensions (if needed, e.g. pdo_sqlite)
RUN docker-php-ext-install pdo pdo_sqlite

# Copy custom php.ini if needed (uncomment if you add php.ini)
# COPY php.ini /usr/local/etc/php/

# Set working directory
WORKDIR /var/www/html

# Copy all project files (will be overridden by volume in docker-compose)
COPY . /var/www/html

# Set permissions (optional, for development)
RUN chown -R www-data:www-data /var/www/html

# Expose port 80
EXPOSE 80
