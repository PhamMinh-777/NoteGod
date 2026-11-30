FROM php:8.4-apache
ENV PORT=80
RUN docker-php-ext-install mysqli pdo pdo_mysql && a2enmod rewrite
RUN echo 'Listen 0.0.0.0:${PORT}' > /etc/apache2/ports.conf
RUN printf '<VirtualHost *:${PORT}>\n\
    DocumentRoot /var/www/frontend\n\
    Alias /api /var/www/backend/api\n\
    Alias /admin /var/www/backend/admin\n\
    <Directory /var/www/frontend>\n\
        Options Indexes FollowSymLinks\n\
        AllowOverride All\n\
        Require all granted\n\
    </Directory>\n\
    <Directory /var/www/backend>\n\
        Options Indexes FollowSymLinks\n\
        AllowOverride All\n\
        Require all granted\n\
    </Directory>\n\
</VirtualHost>\n' > /etc/apache2/sites-available/000-default.conf
RUN printf "upload_max_filesize=25M\npost_max_size=30M\n" > /usr/local/etc/php/conf.d/uploads.ini
COPY backend/ /var/www/backend/
COPY frontend/ /var/www/frontend/
RUN mkdir -p /var/www/frontend/assets/uploads /var/www/backend/storage/logs && \
    chown -R www-data:www-data /var/www/frontend/assets/uploads /var/www/backend/storage
