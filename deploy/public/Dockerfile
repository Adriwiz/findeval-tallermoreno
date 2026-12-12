# Web pública de Taller Moreno: Apache solo con estáticos, sin PHP ni acceso a la BD
FROM httpd:2.4

COPY httpd.conf /usr/local/apache2/conf/httpd.conf
COPY site/ /usr/local/apache2/htdocs/

# El contenido es de root y solo legible: Apache (www-data) no puede modificarlo
RUN rm -f /usr/local/apache2/htdocs/index.html.orig \
    && chown -R root:root /usr/local/apache2/htdocs \
    && find /usr/local/apache2/htdocs -type d -exec chmod 0755 {} \; \
    && find /usr/local/apache2/htdocs -type f -exec chmod 0644 {} \; \
    && httpd -t
