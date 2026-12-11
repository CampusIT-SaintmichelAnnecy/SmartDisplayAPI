# PHP 8.4 avec Apache
FROM php:8.3-apache

# Securite : ne pas annoncer la version de PHP (en-tete X-Powered-By)
RUN echo "expose_php = Off" > "$PHP_INI_DIR/conf.d/zz-securite.ini"

# unzip : nécessaire à Composer pour installer les dépendances (--prefer-dist)
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

# Extensions nécessaires à l'API et au worker MQTT
RUN docker-php-ext-install \
    pdo_mysql \
    sockets \
    pcntl

# Activation du routage Apache
RUN a2enmod rewrite

# Le dossier public contient le point d'entrée de Slim
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri \
    "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf

# Configuration Apache
RUN printf '<Directory /var/www/html/public>\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>\n' \
    > /etc/apache2/conf-available/smartdisplay.conf \
    && a2enconf smartdisplay

# Installation de Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Installation des dépendances
COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

# Copie du projet
COPY . .

EXPOSE 80

CMD ["apache2-foreground"]
