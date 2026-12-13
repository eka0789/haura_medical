FROM serversideup/php:8.4-fpm-nginx
USER root
RUN install-php-extensions intl
USER www-data
COPY --chown=www-data:www-data src/ /var/www/html
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
 && rm -rf /var/www/html/storage/*

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
  CMD curl -fsS http://127.0.0.1:8080/up || exit 1
