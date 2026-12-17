FROM php:8.3-apache
LABEL maintainer="monolite.net"

#
# ATTENTION, replace the indicated time zone with the correct one
#
ARG TIMEZONE=Europe/Rome
ARG VERSION=""


#System packages and php extensions installation
RUN apt-get update \
    && apt-get install -y --no-install-recommends cron tzdata unzip libzip-dev \
    && docker-php-ext-install zip \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite


#Timezone configuration. The clock is that of the host, that must be synchronized
RUN echo "TIMEZONE selected: $TIMEZONE" \
    && ln -snf /usr/share/zoneinfo/$TIMEZONE /etc/localtime && echo $TIMEZONE > /etc/timezone \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo "date.timezone = $TIMEZONE" > "$PHP_INI_DIR/conf.d/timezone.ini"


#Crunz-ui installation
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
RUN composer create-project --no-dev --no-interaction lucatacconi/crunz-ui$VERSION crunz-ui


#Crunz configuration installation
#
# ATTENTION, replace the time zone and configurations indicated with the correct ones
#
COPY crunz.yml /var/www/html/crunz-ui/
RUN chmod +x /var/www/html/crunz-ui/crunz-ui.sh


#Random secret for the access tokens. The default one is public
RUN SECRET=$(php -r "echo bin2hex(random_bytes(32));") \
    && sed -i "s|^JWT_SECRET *=.*|JWT_SECRET = \"$SECRET\"|" /var/www/html/crunz-ui/.env \
    && grep -q "$SECRET" /var/www/html/crunz-ui/.env


#Crunz-ui directory owner configuration
RUN chown -R www-data:www-data /var/www/html/crunz-ui


#Crontab configuration for running crunz-ui task manager. Tasks are executed by www-data, not by root
RUN printf 'PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin\n* * * * * cd /var/www/html/crunz-ui && ./crunz-ui.sh\n' | crontab -u www-data -


#Apache Crunz-ui directory configuration
RUN printf 'Alias "/crunz-ui" "/var/www/html/crunz-ui"\n<Directory /var/www/html/crunz-ui>\n    Options Indexes\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/crunz-ui.conf \
    && a2enconf crunz-ui


#Cron and Apache start
CMD ["sh", "-c", "cron && exec apache2-foreground"]


#Exposure of the port selected for the web service
#
# ATTENTION, replace the port configuration with the correct one if different from 80
#
EXPOSE 80
