# SNU-GM Student Voting Management System — PHP 8.2 + Apache (for Coolify / Docker).
FROM php:8.2-apache

ENV TZ=Africa/Mogadishu

# PHP extensions: pdo_mysql (database), gd (images), zip, mbstring, intl; curl is built in.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
        libzip-dev libonig-dev libicu-dev tzdata \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql gd zip mbstring intl \
 && ln -snf /usr/share/zoneinfo/$TZ /etc/localtime && echo $TZ > /etc/timezone \
 && apt-get purge -y --auto-remove \
 && rm -rf /var/lib/apt/lists/*

# Apache: .htaccess allowed, mod_rewrite + mod_headers, hardening (docker/apache-snugm.conf).
COPY docker/apache-snugm.conf /etc/apache2/conf-available/snugm.conf
RUN a2enmod rewrite headers \
 && sed -ri 's#AllowOverride None#AllowOverride All#g' /etc/apache2/apache2.conf \
 && a2enconf snugm

# Production php.ini.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && { \
      echo 'display_errors = Off'; \
      echo 'log_errors = On'; \
      echo 'error_log = /dev/stderr'; \
      echo 'expose_php = Off'; \
      echo 'upload_max_filesize = 10M'; \
      echo 'post_max_size = 12M'; \
      echo 'memory_limit = 256M'; \
      echo 'max_execution_time = 120'; \
      echo 'date.timezone = Africa/Mogadishu'; \
      echo 'session.cookie_httponly = 1'; \
      echo 'session.use_strict_mode = 1'; \
      echo 'session.gc_maxlifetime = 28800'; \
    } > "$PHP_INI_DIR/conf.d/zz-snugm.ini"

WORKDIR /var/www/html
COPY . /var/www/html/

# The uploads folder is a volume: keep the school logo aside to seed an empty volume on first start.
RUN mkdir -p /usr/local/share/snugm-seed/school \
 && cp uploads/school/snugm_logo.png /usr/local/share/snugm-seed/school/ \
 && mkdir -p uploads/students uploads/candidates uploads/admins uploads/school \
 && chown -R www-data:www-data /var/www/html \
 && find /var/www/html -type d -exec chmod 755 {} \; \
 && find /var/www/html -type f -exec chmod 644 {} \; \
 && chmod +x /var/www/html/docker/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
