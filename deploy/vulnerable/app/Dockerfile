FROM php:8.3-apache

RUN docker-php-ext-install mysqli \
    && printf 'DirectoryIndex login.php index.php index.html\n' \
       > /etc/apache2/conf-available/tm-directory-index.conf \
    && a2enconf tm-directory-index

COPY --chown=www-data:www-data . /var/www/html/

RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/presupuestos \
    && chmod 0750 /var/www/html/uploads

EXPOSE 80
