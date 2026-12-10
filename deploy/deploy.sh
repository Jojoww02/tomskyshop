#!/usr/bin/env bash
# ==============================================================================
# TomSkyShop — Zero-Hassle Production Redeploy Script
# ==============================================================================
# Jalankan setiap kali ada update kode baru di GitHub:
#   sudo bash /var/www/tomskyshop/deploy/deploy.sh
# ==============================================================================
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/tomskyshop}"
BRANCH="${BRANCH:-main}"

if [ "$(id -u)" -ne 0 ]; then
  echo "[ERROR] Jalankan dengan sudo: sudo bash ${APP_DIR}/deploy/deploy.sh" >&2
  exit 1
fi

cd "$APP_DIR"

echo "==> [1/6] Mengaktifkan maintenance mode singkat..."
sudo -u www-data php artisan down --retry=15 || true

trap 'sudo -u www-data php artisan up || true' EXIT

echo "==> [2/6] Menarik kode terbaru dari Git (branch: ${BRANCH})..."
git fetch origin "$BRANCH"
git reset --hard "origin/${BRANCH}"

echo "==> [3/6] Menginstal dependency Composer (Production)..."
COMPOSER_ALLOW_SUPERUSER=1 composer install \
  --no-dev \
  --no-interaction \
  --prefer-dist \
  --optimize-autoloader

echo "==> [4/6] Mem-build aset frontend React 19 / Vite (1 GB RAM Safe)..."
NODE_OPTIONS="--max-old-space-size=1024" npm ci --no-audit --no-fund
NODE_OPTIONS="--max-old-space-size=1024" npm run build
npm cache clean --force >/dev/null 2>&1 || true

echo "==> [5/6] Menjalankan migrasi database & rebuild cache Laravel..."
chown -R www-data:www-data "${APP_DIR}"
chmod -R 775 "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
chmod 640 "${APP_DIR}/.env"

sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan queue:restart

echo "==> [6/6] Reload PHP 8.3-FPM & menonaktifkan maintenance mode..."
systemctl reload php8.3-fpm
sudo -u www-data php artisan up
trap - EXIT

echo "==> Deploy selesai dengan sukses!"
