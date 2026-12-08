# syntax=docker/dockerfile:1
# Production image for Sietch (PHP-FPM + nginx, listens on 8080).
#
# One image, four roles:
#   web        default command; runs migrations and Laravel caches on start (AUTORUN_ENABLED=true)
#   reverb     AUTORUN_ENABLED=false, command: php /var/www/html/artisan reverb:start --host=0.0.0.0 --port=8080
#   queue      AUTORUN_ENABLED=false, command: php /var/www/html/artisan queue:work (broadcasts live updates)
#   scheduler  AUTORUN_ENABLED=false, command: php /var/www/html/artisan schedule:work
#
# Configure via environment (APP_KEY, APP_URL, DB_*, REVERB_*, …); no .env is baked in.
# Mount /var/www/html/storage as a volume: it holds logs, uploads and the OAuth keys of the
# MCP server. It must be writable for the container user 1000:1000 (build args USER_ID / GROUP_ID).

ARG PHP_VERSION=8.5

############################################
# Composer dependencies
############################################
FROM serversideup/php:${PHP_VERSION}-cli AS vendor

USER root
RUN install-php-extensions intl bcmath
USER www-data

WORKDIR /var/www/html

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-dev --no-interaction

############################################
# Frontend build (type-check + Vite)
############################################
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js tsconfig.json ./
COPY resources ./resources
RUN npm run build

############################################
# Runtime
############################################
FROM serversideup/php:${PHP_VERSION}-fpm-nginx

# Run as 1000:1000 so files in the bind-mounted storage/ belong to the usual host user.
ARG USER_ID=1000
ARG GROUP_ID=1000

USER root
RUN install-php-extensions intl bcmath \
    && docker-php-serversideup-set-id www-data ${USER_ID}:${GROUP_ID} \
    && docker-php-serversideup-set-file-permissions --owner ${USER_ID}:${GROUP_ID} --service fpm-nginx

# A bind-mounted storage/ starts empty; recreate Laravel's structure before the automations run.
COPY --chmod=755 <<'EOF' /etc/entrypoint.d/20-laravel-storage.sh
#!/bin/sh
storage="${APP_BASE_DIR:-/var/www/html}/storage"

if ! mkdir -p "$storage/app/public" "$storage/app/private" "$storage/framework/cache/data" \
    "$storage/framework/sessions" "$storage/framework/views" "$storage/logs" 2>/dev/null \
    || [ ! -w "$storage/framework/views" ]; then
    echo "❌ $storage is not writable for $(id -un) ($(id -u):$(id -g)). On the host run: chown -R $(id -u):$(id -g) <storage dir>" >&2
    exit 1
fi
EOF

# The MCP server signs OAuth tokens with these keys. Generate them once into the persistent
# storage/ (only the web container does it; the others wait for it to exist).
COPY --chmod=755 <<'EOF' /etc/entrypoint.d/25-passport-keys.sh
#!/bin/sh
base="${APP_BASE_DIR:-/var/www/html}"

if [ ! -f "$base/storage/oauth-private.key" ] && [ "${AUTORUN_ENABLED:-false}" = "true" ]; then
    echo "🔑 Generating OAuth keys for the MCP server"
    php "$base/artisan" passport:keys --no-interaction
    chmod 600 "$base/storage/oauth-private.key"
fi
EOF

USER www-data

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION_ISOLATION=true

WORKDIR /var/www/html

COPY --chown=www-data:www-data --from=vendor /var/www/html ./
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

EXPOSE 8080
