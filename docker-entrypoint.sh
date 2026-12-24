#!/bin/sh
set -e

# Ensure Laravel storage and cache directories exist and are writable.
# This is critical for Docker volume mounts (e.g. .:/app) where the host directory
# may have different ownership/permissions (common with aaPanel).
# 777 allows the root process (FrankenPHP/Octane) to always write logs, sessions, views, etc.
# even if the mounted dir on host was created with restrictive perms.
mkdir -p /app/storage/logs \
         /app/storage/app/public/payment-methods \
         /app/storage/framework/cache \
         /app/storage/framework/sessions \
         /app/storage/framework/views \
         /app/bootstrap/cache

chmod -R 777 /app/storage /app/bootstrap/cache

# OPcache revalidation: production serves immutable code (fastest), while local
# keeps revalidating so edits to the bind-mounted source are picked up.
if [ "${APP_ENV:-}" = "production" ] || [ "${APP_ENV:-}" = "prod" ]; then
    echo "opcache.validate_timestamps=0" > /usr/local/etc/php/conf.d/zz-env-opcache.ini
else
    echo "opcache.validate_timestamps=1" > /usr/local/etc/php/conf.d/zz-env-opcache.ini
    echo "opcache.revalidate_freq=0" >> /usr/local/etc/php/conf.d/zz-env-opcache.ini
fi

# Ensure public/storage symlink exists for serving uploaded public files
if [ ! -L /app/public/storage ] && [ ! -e /app/public/storage ]; then
    php artisan storage:link --force || true
fi

# Sync freshly built Vite assets from the image into /app/public/build (which is
# bind-mounted from the host in docker-compose.yml). Without this, rebuilding the
# image leaves stale host assets shadowing the new build unless deploy.sh ran.
if [ "${SYNC_PUBLIC_BUILD:-true}" = "true" ] && [ -d /app/.image-public-build ]; then
    mkdir -p /app/public/build
    rm -rf /app/public/build/assets /app/public/build/manifest.json
    cp -a /app/.image-public-build/. /app/public/build/
fi

# Also make sure built assets (public/build) are world-readable inside container
chmod -R 755 /app/public/build || true

# Optional: fix any existing files (in case previous runs created root-owned files)
# find /app/storage /app/bootstrap/cache -exec chown root:root {} + 2>/dev/null || true

echo "Laravel writable dirs prepared."

# Because of the volume mount (.:/app), the host directory overrides the image's
# vendor/ directory. If vendor/ is missing or incomplete (e.g. first deploy or
# fresh clone on the server), install dependencies now.
if [ ! -f /app/vendor/autoload.php ]; then
    echo "vendor/ not found, running composer install..."
    composer install --no-interaction --no-dev --prefer-dist --optimize-autoloader
fi

# Clear stale config/cache/views so queue connectors and Vite assets are always picked up correctly after deployments.
php artisan config:clear --no-interaction 2>/dev/null || true
php artisan cache:clear --no-interaction 2>/dev/null || true
php artisan view:clear --no-interaction 2>/dev/null || true

echo "Laravel config, cache & views cleared."

# In production, cache config & routes for maximum Octane throughput
if [ "${APP_ENV:-}" = "production" ] || [ "${APP_ENV:-}" = "prod" ]; then
    echo "Caching config, routes and events for production..."
    php artisan config:cache --no-interaction 2>/dev/null || true
    php artisan route:cache --no-interaction 2>/dev/null || true
    php artisan event:cache --no-interaction 2>/dev/null || true
fi

# -----------------------------------------------------------------------------
# Database Migrations & Seeders
# -----------------------------------------------------------------------------
if [ "${AUTO_MIGRATE:-true}" = "true" ]; then
    echo "Running database migrations..."
    php artisan migrate --force --no-interaction || echo "Warning: Migration failed or database not reachable yet."
fi

if [ "${AUTO_SEED:-false}" = "true" ]; then
    echo "Running database seeders..."
    if [ "${SEED_CLASS:-}" != "" ]; then
        php artisan db:seed --class="${SEED_CLASS}" --force --no-interaction || true
    else
        php artisan db:seed --class=InitSeeder --force --no-interaction || true
    fi
fi

# Run the original command (supervisord by default)
exec "$@"
