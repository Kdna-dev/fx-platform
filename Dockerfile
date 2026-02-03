FROM php:8.2-apache

RUN docker-php-ext-install pdo pdo_mysql sockets

# Configuramos Apache para que apunte a /var/www/html/public
ENV APACHE_DOCUMENT_ROOT /var/www/html/public

RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Habilitamos rewrite por si acaso
RUN a2enmod rewrite

# Ajustamos permisos de la carpeta para el usuario de Apache
RUN chown -R www-data:www-data /var/www/html