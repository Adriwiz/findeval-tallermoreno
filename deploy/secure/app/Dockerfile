FROM php:8.3-apache

# Solo HTTPS: se quita el VirtualHost por defecto del puerto 80 y su Listen
RUN docker-php-ext-install mysqli \
    && printf 'DirectoryIndex login.php index.php index.html\n' \
       > /etc/apache2/conf-available/tm-directory-index.conf \
    && a2enmod headers reqtimeout allowmethods ssl \
    && a2dismod -f autoindex status negotiation \
    && a2dissite 000-default \
    && printf '# Los Listen están en tm-admin-ssl.conf (solo 443)\n' > /etc/apache2/ports.conf

COPY apache-hardening.conf /etc/apache2/conf-available/tm-hardening.conf
COPY admin-ssl.conf /etc/apache2/sites-available/tm-admin-ssl.conf
COPY php-hardening.ini /usr/local/etc/php/conf.d/zz-tm-hardening.ini

COPY --chown=root:www-data *.php /var/www/html/

# Certificados provisionales solo para que "apachectl configtest" pueda validar la
# configuración al construir. La clave de esa CA provisional se borra: ningún certificado
# de cliente puede validarse contra ella, así que si en ejecución faltan los reales,
# el panel queda cerrado (falla en cerrado, no en abierto).
RUN mkdir -p /etc/apache2/tm-pki && cd /etc/apache2/tm-pki \
    && openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=provisional" \
       -keyout /tmp/ca.key -out ca.crt 2>/dev/null \
    && openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=provisional" \
       -keyout server.key -out server.crt 2>/dev/null \
    && printf '[ca]\ndefault_ca=c\n[c]\ndatabase=/tmp/idx\ncrlnumber=/tmp/crln\ndefault_md=sha256\ndefault_crl_days=1\n' > /tmp/ca.cnf \
    && : > /tmp/idx && echo 01 > /tmp/crln \
    && openssl ca -config /tmp/ca.cnf -gencrl -cert ca.crt -keyfile /tmp/ca.key -out ca.crl 2>/dev/null \
    && rm -f /tmp/ca.key /tmp/ca.cnf /tmp/idx* /tmp/crln* && chmod 0600 server.key

RUN a2enconf tm-directory-index tm-hardening \
    && a2ensite tm-admin-ssl \
    && chown -R root:www-data /var/www/html \
    && find /var/www/html -type d -exec chmod 0750 {} \; \
    && find /var/www/html -type f -exec chmod 0640 {} \; \
    && mkdir -p /var/lib/tallermoreno/uploads /var/lib/tallermoreno/budgets \
    && chown root:www-data /var/lib/tallermoreno /var/lib/tallermoreno/budgets \
    && chmod 0750 /var/lib/tallermoreno /var/lib/tallermoreno/budgets \
    && chown www-data:www-data /var/lib/tallermoreno/uploads \
    && chmod 0750 /var/lib/tallermoreno/uploads \
    && apachectl configtest

EXPOSE 443
