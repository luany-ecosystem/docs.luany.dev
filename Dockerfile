# docs.luany.dev — FrankenPHP (Caddy + PHP in one process).
# The docs content is NOT baked in: mount a checkout of luany-ecosystem/docs at /docs
# and `git pull` it to publish (no rebuild, no restart). See deploy/README.md.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json ./
# Resolve for the runtime's PHP, not the composer image's.
RUN composer config platform.php 8.3.0 \
 && composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-req=ext-*

FROM dunglas/frankenphp:1-php8.3-alpine

# git: "updated on" dates come from the docs history.
RUN apk add --no-cache git \
 && install-php-extensions opcache \
 && git config --system --add safe.directory /docs \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY deploy/php.ini "$PHP_INI_DIR/conf.d/zz-docs.ini"
COPY deploy/Caddyfile /etc/frankenphp/Caddyfile

WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN rm -rf .env tests storage/cache/* storage/logs/* \
 && mkdir -p storage/cache/views storage/cache/docs storage/logs storage/sessions \
 && chown -R www-data:www-data storage

ENV APP_ENV=production APP_DEBUG=false DOCS_PATH=/docs SERVER_NAME=:80 \
    XDG_CONFIG_HOME=/tmp/caddy XDG_DATA_HOME=/tmp/caddy
USER www-data
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s CMD wget -qO /dev/null http://127.0.0.1/ || exit 1

# Compiled views belong to the image that compiled them: start clean (rendered pages and releases stay).
CMD ["sh", "-c", "rm -rf /app/storage/cache/views/* && exec frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile"]
