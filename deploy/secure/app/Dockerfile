FROM php:8.3-apache

RUN docker-php-ext-install mysqli \
    && printf 'DirectoryIndex login.php index.php index.html\n' \
       > /etc/apache2/conf-available/tm-directory-index.conf \
    && a2enmod headers reqtimeout allowmethods

COPY apache-hardening.conf /etc/apache2/conf-available/tm-hardening.conf
COPY php-hardening.ini /usr/local/etc/php/conf.d/zz-tm-hardening.ini

COPY --chown=root:www-data *.php /var/www/html/

RUN a2enconf tm-directory-index tm-hardening \
    && chown -R root:www-data /var/www/html \
    && find /var/www/html -type d -exec chmod 0750 {} \; \
    && find /var/www/html -type f -exec chmod 0640 {} \; \
    && mkdir -p /var/lib/tallermoreno/uploads /var/lib/tallermoreno/budgets \
    && chown root:www-data /var/lib/tallermoreno /var/lib/tallermoreno/budgets \
    && chmod 0750 /var/lib/tallermoreno /var/lib/tallermoreno/budgets \
    && chown www-data:www-data /var/lib/tallermoreno/uploads \
    && chmod 0750 /var/lib/tallermoreno/uploads \
    && apachectl configtest
