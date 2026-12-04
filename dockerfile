FROM php:8.2-apache

# Copy application files into the container web directory
COPY . /var/www/html/

# Set working directory
WORKDIR /var/www/html/

# (Optional) Install extensions or composer if needed
RUN docker-php-ext-install pdo pdo_mysql

EXPOSE 80