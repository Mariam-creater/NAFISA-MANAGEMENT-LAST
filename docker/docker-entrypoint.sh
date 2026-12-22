#!/bin/sh
set -e

echo "==> [Entrypoint] Preparing Cyclemat Hostel Laravel production environment..."

# Warn if APP_KEY is not set persistently in environment variables
if [ -z "$APP_KEY" ]; then
    echo "==> [Entrypoint] WARNING: APP_KEY is not set. Generating a temporary key (set APP_KEY in Render env vars for persistent sessions)."
    export APP_KEY=$(php artisan key:generate --show)
fi

# Ensure storage and cache directories exist
mkdir -p /app/storage/framework/cache/data \
         /app/storage/framework/sessions \
         /app/storage/framework/views \
         /app/storage/logs \
         /app/storage/app/backups \
         /app/bootstrap/cache

chown -R www-data:www-data /app/storage /app/bootstrap/cache
chmod -R 775 /app/storage /app/bootstrap/cache

# Support inline Cloud MySQL CA certificate (e.g. Aiven / TiDB Cloud PEM pasted in Render env var)
if [ -n "$MYSQL_ATTR_SSL_CA_CONTENT" ]; then
    echo "==> [Entrypoint] Writing Cloud MySQL CA certificate to /tmp/mysql-ca.pem..."
    printf "%s\n" "$MYSQL_ATTR_SSL_CA_CONTENT" > /tmp/mysql-ca.pem
    chmod 644 /tmp/mysql-ca.pem
    export MYSQL_ATTR_SSL_CA="/tmp/mysql-ca.pem"
fi

# Guardrail: Prevent accidental ephemeral SQLite usage in production
if [ "$APP_ENV" = "production" ] && [ "$DB_CONNECTION" != "mysql" ] && [ "$DB_CONNECTION" != "mariadb" ]; then
    echo "==> [Entrypoint] ERROR: Production requires external MySQL/MariaDB (DB_CONNECTION=mysql). Refusing to fall back to ephemeral SQLite."
    exit 1
fi

# Create storage symlink (safe, idempotent)
php artisan storage:link --no-interaction || true

# Run ONLY safe, non-destructive migrations (NEVER migrate:fresh, migrate:reset, or sample seeders)
echo "==> [Entrypoint] Running non-destructive database migrations..."
php artisan migrate --force --no-interaction

# Ensure authorized admin login account exists (safe updateOrInsert on users table only)
echo "==> [Entrypoint] Ensuring admin account exists..."
php artisan db:seed --class=AdminUserSeeder --force --no-interaction || true

# Cache config, routes, and views for optimal production performance
echo "==> [Entrypoint] Caching config, routes, and views..."
php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

echo "==> [Entrypoint] Starting FrankenPHP on port ${PORT:-80}..."
exec frankenphp run --config /etc/caddy/Caddyfile
