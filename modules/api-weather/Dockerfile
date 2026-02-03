FROM php:8.3-alpine

RUN apk update && apk upgrade

# (Optionnel) si tu veux garder xdebug, sinon tu peux enlever
# https://github.com/mlocati/docker-php-extension-installer
RUN curl -sSL https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions -o - | sh -s \
      sockets

WORKDIR /app/modules/api-weather

# Copier uniquement le service api-weather + packages si nécessaires
COPY ./modules/api-weather /app/modules/api-weather
COPY ./packages /app/packages

# Composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN curl -s https://getcomposer.org/installer | php
RUN mv composer.phar /usr/local/bin/composer
RUN alias composer='php bin/composer'
RUN composer install --no-ansi --no-dev --no-interaction --no-plugins --no-progress --no-scripts --optimize-autoloader
RUN rm /usr/local/bin/composer

EXPOSE 8080

HEALTHCHECK CMD wget -qO- http://127.0.0.1:8080/health || exit 1

# Lancer un serveur HTTP PHP sur 8080, en utilisant src/ comme docroot
CMD ["php", "-S", "0.0.0.0:8080", "-t", "src", "src/index.php"]
