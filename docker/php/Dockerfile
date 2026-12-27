FROM php:8.3-apache
RUN docker-php-ext-install mysqli pdo_mysql && a2enmod rewrite headers
COPY docker/php/site.conf /etc/apache2/sites-available/000-default.conf
COPY ./ /var/www/html/
