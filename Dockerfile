# CampusCart container image: PHP 8.2 + Apache.
# Used by docker-compose.yml together with a MariaDB container.

# --- Stage 1: install PHP dependencies (Dompdf) with Composer ---
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --ignore-platform-reqs

# --- Stage 2: the web server ---
FROM php:8.2-apache

# pdo_mysql for the database; curl, mbstring and fileinfo are already built in.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    # Allow the project's .htaccess files (they block private folders and .env)
    && sed -ri 's#AllowOverride None#AllowOverride All#g' /etc/apache2/apache2.conf \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

# Upload limits that match the app (6 photos x 5 MB)
RUN { echo 'upload_max_filesize=8M'; echo 'post_max_size=40M'; echo 'expose_php=Off'; } \
    > /usr/local/etc/php/conf.d/campuscart.ini

WORKDIR /var/www/html
COPY . .
COPY --from=vendor /app/vendor ./vendor

# Settings come from environment variables (docker-compose.yml); .env only
# provides harmless defaults and never contains real secrets in the image.
RUN cp .env.example .env \
    && mkdir -p uploads/listings storage/ratelimit \
    && chown -R www-data:www-data uploads storage

EXPOSE 80
