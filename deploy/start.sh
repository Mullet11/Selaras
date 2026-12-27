#!/bin/sh
# Dijalankan setiap kali versi online menyala: siapkan database, nyalakan pemantau Shopify, lalu web.
set -e

php artisan migrate --force
php artisan storage:link --force
php artisan optimize

# Pemantau dan web berada di satu container, jadi cukup satu service di Railway.
# SELARAS_SYNC=off mematikan pemantau (mis. saat demo kembali memakai laptop).
if [ "${SELARAS_SYNC:-on}" != "off" ]; then
    (
        while true; do
            php artisan selaras:shopify-sync --watch || true
            echo "Pemantau Shopify berhenti, dinyalakan lagi dalam 5 detik."
            sleep 5
        done
    ) &
else
    echo "Pemantau Shopify dimatikan (SELARAS_SYNC=off)."
fi

export SERVER_NAME=":${PORT:-8080}"
exec frankenphp run --config /etc/caddy/Caddyfile
