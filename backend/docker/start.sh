#!/bin/sh
set -eu

port=${PORT:-10000}
proxy_key=${COMERCIAL360_PROXY_KEY:-}
case "$port" in ''|*[!0-9]*) echo 'PORT inválido.' >&2; exit 1;; esac

if [ "${APP_ENV:-}" != production ] || [ "${APP_DEBUG:-}" != false ] ||
   [ "${SESSION_SECURE_COOKIE:-}" != true ] || [ "${SESSION_DRIVER:-}" != database ] ||
   [ "${CACHE_STORE:-}" != database ] || [ -z "${APP_KEY:-}" ] ||
   [ "${#proxy_key}" -lt 32 ] || [ -z "${SANCTUM_STATEFUL_DOMAINS:-}" ]; then
    echo 'Configuración de producción incompleta.' >&2
    exit 1
fi
case "${APP_URL:-}" in https://?*) ;; *) echo 'APP_URL debe usar HTTPS.' >&2; exit 1;; esac
if [ "${SESSION_DOMAIN:-null}" != null ] || [ "${SESSION_SAME_SITE:-}" != lax ]; then
    echo 'Las cookies deben usar el host público y SameSite=lax.' >&2
    exit 1
fi

sed -i "s/^Listen 80$/Listen $port/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:$port>/" /etc/apache2/sites-available/000-default.conf
php artisan config:cache
exec apache2-foreground
