FROM php:8.2-apache

# Install database extensions needed for your app
RUN docker-php-ext-install pdo pdo_mysql

# Copy all project files into the container
COPY . /var/www/html/

# Point Apache document root to the 'public' folder
RUN sed -i 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf
RUN sed -i 's!/var/www/!/var/www/html/public!g' /etc/apache2/apache2.conf

# Enable Apache mod_rewrite
RUN a2enmod rewrite

EXPOSE 80