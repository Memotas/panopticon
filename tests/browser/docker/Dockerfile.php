# Apache 2.4 + PHP-FPM image of the browser tests: tests/WebServer's image, built from the working copy.
#
# It differs from tests/WebServer/docker/Dockerfile.fpm only in where it takes the vhost and the entrypoint from: the
# root .dockerignore excludes /tests (rightly, for the production image), so they come from an additional build
# context (see compose.yml) instead of from the main one.
ARG PHP_VERSION="8.4"
FROM php:${PHP_VERSION}-fpm

RUN apt-get update \
    && apt-get install -y --no-install-recommends apache2 curl \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install -j"$(nproc)" mysqli

COPY assets/php.ini /usr/local/etc/php/conf.d/php.ini

RUN a2enmod proxy proxy_fcgi rewrite setenvif \
    && a2dissite 000-default

COPY --from=webserver panopticon-fpm.conf /etc/apache2/sites-available/panopticon.conf
RUN a2ensite panopticon

# The application files (as filtered by the root .dockerignore).
COPY . /var/www/html

COPY --from=webserver docker-entrypoint-fpm.sh /usr/local/bin/docker-entrypoint-fpm.sh
RUN chmod +x /usr/local/bin/docker-entrypoint-fpm.sh

ENTRYPOINT ["bash", "/usr/local/bin/docker-entrypoint-fpm.sh"]
