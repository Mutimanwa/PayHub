#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

# En développement, le code source est monté par bind-mount :
# /var/www/html/vendor est un volume dédié à peupler si vide.
if [ ! -f vendor/autoload.php ]; then
    echo "Installation des dépendances Composer dans le volume vendor..."
    composer install --no-interaction --prefer-dist
fi

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

if ! grep -Eq '^APP_KEY=base64:.+' .env 2>/dev/null && [ -z "${APP_KEY:-}" ]; then
    php artisan key:generate --ansi --force
fi

mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache || true

if [ "${AUTO_MIGRATE:-false}" = "true" ]; then
    php artisan migrate --seed --force
fi

exec "$@"
