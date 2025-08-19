FROM php:8.4-apache


COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80