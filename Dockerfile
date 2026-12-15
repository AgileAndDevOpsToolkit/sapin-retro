FROM php:8.4-apache
RUN mkdir -p /var/www/data && chown www-data:www-data /var/www/data \
    && chmod 750 /var/www/data
COPY public/ /var/www/html/
RUN php -l /var/www/html/api.php
