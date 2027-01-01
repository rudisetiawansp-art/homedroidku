#!/usr/bin/env sh
set -eu

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
APP_ROOT="$(CDPATH= cd -- "${SCRIPT_DIR}/.." && pwd)"
cd "$APP_ROOT"

# Pastikan storage persisten & database termigrasi secara idempoten sebelum melayani trafik
php bin/migrate.php

LISTEN_HOST="${HOST:-0.0.0.0}"
LISTEN_PORT="${PORT:-8080}"

echo "Menjalankan MyWork pada http://${LISTEN_HOST}:${LISTEN_PORT} (docroot: public/)"
exec php -S "${LISTEN_HOST}:${LISTEN_PORT}" -t public public/router.php
