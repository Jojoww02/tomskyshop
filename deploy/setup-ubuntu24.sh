#!/usr/bin/env bash
# ==============================================================================
# TomSkyShop — Automated Production Provisioning Script (Ubuntu 24.04 LTS)
# Dioptimalkan khusus untuk VPS 1 vCPU / 1 GB RAM / 20 GB NVMe & Custom SSH Port
# ==============================================================================
# Cara pakai:
#   sudo DOMAIN=tomskyshop.com RUN_SEED=true bash deploy/setup-ubuntu24.sh
#
# Opsional (bila memakai IP Dedicated penuh tanpa reverse-proxy panel provider):
#   sudo DOMAIN=tomskyshop.com ENABLE_SSL=true ADMIN_EMAIL=admin@tomskyshop.com bash deploy/setup-ubuntu24.sh
# ==============================================================================
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "[ERROR] Jalankan skrip ini dengan sudo / root:" >&2
  echo "        sudo DOMAIN=domain-anda.com RUN_SEED=true bash deploy/setup-ubuntu24.sh" >&2
  exit 1
fi

APP_DIR="${APP_DIR:-/var/www/tomskyshop}"
SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DOMAIN="${DOMAIN:-}"
ADMIN_EMAIL="${ADMIN_EMAIL:-}"
ENABLE_SSL="${ENABLE_SSL:-false}"
RUN_SEED="${RUN_SEED:-false}"
SSH_EXTRA_PORT="${SSH_PORT:-20107}"
DB_NAME="${DB_NAME:-tomskyshop}"
DB_USER="${DB_USER:-tomskyshop}"
DB_PASS="${DB_PASS:-}"

if [ -z "$DOMAIN" ]; then
  read -r -p "Masukkan nama domain produksi (contoh: tomskyshop.com): " DOMAIN
fi

DOMAIN="$(echo "$DOMAIN" | sed -E 's#^https?://##' | sed -E 's#/.*$##' | tr '[:upper:]' '[:lower:]')"
if [ -z "$DOMAIN" ]; then
  echo "[ERROR] Nama domain tidak boleh kosong." >&2
  exit 1
fi

echo "=================================================================="
echo " Memulai Provisioning Production TomSkyShop (1 GB RAM Optimized)"
echo " Domain   : ${DOMAIN}"
echo " App Dir  : ${APP_DIR}"
echo "=================================================================="

# ------------------------------------------------------------------------------
# 1. Timezone WIB (Asia/Jakarta) & Sinkronisasi Jam NTP (Kritis untuk QRIS)
# ------------------------------------------------------------------------------
echo "[1/11] Mengatur Timezone Asia/Jakarta & NTP Sync..."
timedatectl set-timezone Asia/Jakarta
timedatectl set-ntp true || true

# ------------------------------------------------------------------------------
# 2. Swap Total ~3 GB (Tambahkan /swapfile-extra 2.5 GB bila swap bawaan < 2 GB)
# ------------------------------------------------------------------------------
echo "[2/11] Memastikan kapasitas Swap memory >= 2.5 GB..."
TOTAL_SWAP_MB="$(free -m | awk '/^Swap:/ {print $2}')"
if [ "${TOTAL_SWAP_MB:-0}" -lt 2000 ]; then
  EXTRA_SWAP="/swapfile-extra"
  if [ ! -f "$EXTRA_SWAP" ]; then
    fallocate -l 2560M "$EXTRA_SWAP" || dd if=/dev/zero of="$EXTRA_SWAP" bs=1M count=2560
    chmod 600 "$EXTRA_SWAP"
    mkswap "$EXTRA_SWAP"
  fi
  swapon "$EXTRA_SWAP" || true
  if ! grep -q "$EXTRA_SWAP" /etc/fstab; then
    echo "${EXTRA_SWAP} none swap sw 0 0" >> /etc/fstab
  fi
fi
sysctl vm.swappiness=10 >/dev/null || true
if ! grep -q 'vm.swappiness' /etc/sysctl.conf; then
  echo 'vm.swappiness=10' >> /etc/sysctl.conf
fi

# ------------------------------------------------------------------------------
# 3. Install Paket Sistem, Nginx, PHP 8.3, PostgreSQL 16, Redis, Supervisor, Certbot
# ------------------------------------------------------------------------------
echo "[3/11] Menginstal paket sistem, PHP 8.3-FPM, PostgreSQL, Redis, Nginx, & Certbot..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y \
  ca-certificates \
  curl \
  gnupg \
  git \
  rsync \
  unzip \
  ufw \
  acl \
  nginx \
  postgresql \
  postgresql-contrib \
  redis-server \
  supervisor \
  certbot \
  python3-certbot-nginx \
  php8.3-fpm \
  php8.3-cli \
  php8.3-common \
  php8.3-pgsql \
  php8.3-redis \
  php8.3-bcmath \
  php8.3-curl \
  php8.3-mbstring \
  php8.3-xml \
  php8.3-zip \
  php8.3-intl \
  php8.3-opcache

# ------------------------------------------------------------------------------
# 4. Tuning Hemat Memori Khusus VPS 1 GB RAM (PHP-FPM + PostgreSQL + Redis)
# ------------------------------------------------------------------------------
echo "[4/11] Menerapkan profil hemat memori (1 GB RAM) pada PHP-FPM, PostgreSQL, & Redis..."
FPM_POOL="/etc/php/8.3/fpm/pool.d/www.conf"
if [ -f "$FPM_POOL" ]; then
  sed -i 's/^pm = .*/pm = ondemand/' "$FPM_POOL"
  sed -i 's/^pm\.max_children = .*/pm.max_children = 6/' "$FPM_POOL"
  sed -i 's/^;\?pm\.process_idle_timeout = .*/pm.process_idle_timeout = 10s/' "$FPM_POOL"
  sed -i 's/^;\?pm\.max_requests = .*/pm.max_requests = 500/' "$FPM_POOL"
fi

for PG_CONF_DIR in /etc/postgresql/*/main/conf.d; do
  if [ -d "$PG_CONF_DIR" ]; then
    cat > "${PG_CONF_DIR}/99-tomskyshop-1gb.conf" <<'EOF'
max_connections = 30
shared_buffers = 128MB
effective_cache_size = 256MB
work_mem = 4MB
maintenance_work_mem = 32MB
EOF
  fi
done

if [ -f /etc/redis/redis.conf ] && ! grep -q 'tomskyshop-1gb-tuning' /etc/redis/redis.conf; then
  cat >> /etc/redis/redis.conf <<'EOF'

# tomskyshop-1gb-tuning
maxmemory 64mb
maxmemory-policy allkeys-lru
EOF
fi

systemctl enable --now postgresql redis-server php8.3-fpm nginx supervisor
systemctl restart postgresql redis-server php8.3-fpm

# ------------------------------------------------------------------------------
# 5. Install Node.js 22 LTS & Composer 2
# ------------------------------------------------------------------------------
echo "[5/11] Memastikan Node.js >= 20 & Composer 2 tersedia..."
NEED_NODE=true
if command -v node >/dev/null 2>&1; then
  NODE_MAJOR="$(node -p 'process.versions.node.split(".")[0]')"
  if [ "$NODE_MAJOR" -ge 20 ]; then
    NEED_NODE=false
  fi
fi

if [ "$NEED_NODE" = "true" ]; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -y nodejs
fi

if ! command -v composer >/dev/null 2>&1; then
  EXPECTED_CHECKSUM="$(php -r 'copy("https://composer.github.io/installer.sig", "php://stdout");')"
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  ACTUAL_CHECKSUM="$(php -r "echo hash_file('sha384', 'composer-setup.php');")"
  if [ "$EXPECTED_CHECKSUM" != "$ACTUAL_CHECKSUM" ]; then
    rm -f composer-setup.php
    echo "[ERROR] Checksum installer Composer tidak cocok!" >&2
    exit 1
  fi
  php composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet
  rm -f composer-setup.php
fi

# ------------------------------------------------------------------------------
# 6. Konfigurasi Firewall UFW (Aman untuk SSH Port 22 + 20107 + Port Aktif sshd)
# ------------------------------------------------------------------------------
echo "[6/11] Mengamankan UFW Firewall (tetap mengizinkan SSH port 22 & ${SSH_EXTRA_PORT})..."
ufw allow 22/tcp >/dev/null || true
if [ -n "$SSH_EXTRA_PORT" ]; then
  ufw allow "${SSH_EXTRA_PORT}/tcp" >/dev/null || true
fi

DETECTED_SSH_PORTS="$(grep -Eh '^[[:space:]]*Port[[:space:]]+[0-9]+' /etc/ssh/sshd_config /etc/ssh/sshd_config.d/*.conf 2>/dev/null | awk '{print $2}' | sort -u || true)"
for P in $DETECTED_SSH_PORTS; do
  ufw allow "${P}/tcp" >/dev/null || true
done

if [ -n "${SSH_CONNECTION:-}" ]; then
  ACTIVE_SSH_LOCAL_PORT="$(echo "$SSH_CONNECTION" | awk '{print $4}')"
  if [ -n "$ACTIVE_SSH_LOCAL_PORT" ]; then
    ufw allow "${ACTIVE_SSH_LOCAL_PORT}/tcp" >/dev/null || true
  fi
fi

ufw allow 'Nginx Full' >/dev/null
ufw allow 8080/tcp >/dev/null || true
ufw allow 28080/tcp >/dev/null || true
ufw --force enable >/dev/null

# ------------------------------------------------------------------------------
# 7. Siapkan Direktori Aplikasi di /var/www/tomskyshop
# ------------------------------------------------------------------------------
echo "[7/11] Menyiapkan direktori aplikasi di ${APP_DIR}..."
if [ "$SOURCE_DIR" != "$APP_DIR" ]; then
  mkdir -p "$APP_DIR"
  rsync -a --exclude='node_modules' --exclude='vendor' --exclude='.env' "${SOURCE_DIR}/" "${APP_DIR}/"
fi

cd "$APP_DIR"
git config --global --add safe.directory "$APP_DIR" || true

# ------------------------------------------------------------------------------
# 8. Setup User & Database PostgreSQL
# ------------------------------------------------------------------------------
echo "[8/11] Menyiapkan database PostgreSQL (${DB_NAME})..."
if [ -z "$DB_PASS" ]; then
  if [ -f "${APP_DIR}/.env" ] && grep -q '^DB_PASSWORD=' "${APP_DIR}/.env"; then
    EXISTING_PASS="$(grep '^DB_PASSWORD=' "${APP_DIR}/.env" | head -n1 | cut -d= -f2-)"
    if [ -n "$EXISTING_PASS" ] && [ "$EXISTING_PASS" != "GANTI_PASSWORD_DB_KUAT" ]; then
      DB_PASS="$EXISTING_PASS"
    fi
  fi
fi

if [ -z "$DB_PASS" ]; then
  DB_PASS="$(openssl rand -hex 16)"
fi

sudo -u postgres psql -tc "SELECT 1 FROM pg_roles WHERE rolname = '${DB_USER}'" | grep -q 1 \
  || sudo -u postgres psql -c "CREATE USER ${DB_USER} WITH PASSWORD '${DB_PASS}';"
sudo -u postgres psql -c "ALTER USER ${DB_USER} WITH PASSWORD '${DB_PASS}';" >/dev/null

sudo -u postgres psql -tc "SELECT 1 FROM pg_database WHERE datname = '${DB_NAME}'" | grep -q 1 \
  || sudo -u postgres psql -c "CREATE DATABASE ${DB_NAME} OWNER ${DB_USER};"

# ------------------------------------------------------------------------------
# 9. Pasang Systemd ShopeePay Detector (127.0.0.1:3002) & Sinkronkan API Key ke .env
# ------------------------------------------------------------------------------
echo "[9/11] Memasang daemon ShopeePay Partner Detector..."
bash "${APP_DIR}/shopee-partner/install.sh"

DETECTOR_KEY=""
if [ -f /opt/shopeepay-detector/.env ]; then
  DETECTOR_KEY="$(grep '^DETECTOR_API_KEY=' /opt/shopeepay-detector/.env | head -n1 | cut -d= -f2- || true)"
fi

if [ ! -f "${APP_DIR}/.env" ]; then
  cp "${APP_DIR}/.env.production.example" "${APP_DIR}/.env"
fi

sed -i "s|^APP_URL=.*|APP_URL=https://${DOMAIN}|" "${APP_DIR}/.env"
sed -i "s|^DANA_ORIGIN=.*|DANA_ORIGIN=https://${DOMAIN}|" "${APP_DIR}/.env"
sed -i "s|^DANA_PUBLIC_BASE_URL=.*|DANA_PUBLIC_BASE_URL=https://${DOMAIN}|" "${APP_DIR}/.env"
sed -i "s|^DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|" "${APP_DIR}/.env"
sed -i "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USER}|" "${APP_DIR}/.env"
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS}|" "${APP_DIR}/.env"
sed -i "s|^PAYMENT_GATEWAY_SIMULATOR=.*|PAYMENT_GATEWAY_SIMULATOR=false|" "${APP_DIR}/.env"
if [ -n "$DETECTOR_KEY" ]; then
  sed -i "s|^SHOPEEPAY_DETECTOR_API_KEY=.*|SHOPEEPAY_DETECTOR_API_KEY=${DETECTOR_KEY}|" "${APP_DIR}/.env"
fi
chmod 640 "${APP_DIR}/.env"

# ------------------------------------------------------------------------------
# 10. Build Composer, Frontend Vite (1GB Safe), Migrasi DB, & Pembersihan Cache Disk
# ------------------------------------------------------------------------------
echo "[10/11] Menjalankan Composer, Vite Build, & Migrasi Database..."
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

COMPOSER_ALLOW_SUPERUSER=1 composer install \
  --no-dev \
  --no-interaction \
  --prefer-dist \
  --optimize-autoloader

if ! grep -q '^APP_KEY=base64:' "${APP_DIR}/.env"; then
  php artisan key:generate --force
fi

if [ ! -f "${APP_DIR}/public/build/manifest.json" ] || [ "${FORCE_NPM_BUILD:-false}" = "true" ]; then
  NODE_OPTIONS="--max-old-space-size=1024" npm ci --no-audit --no-fund
  NODE_OPTIONS="--max-old-space-size=1024" npm run build
  npm cache clean --force >/dev/null 2>&1 || true
else
  echo "Bundle frontend public/build/manifest.json sudah tersedia; melewati npm ci & vite build."
fi
apt-get clean

php artisan storage:link || true
php artisan migrate --force

if [ "$RUN_SEED" = "true" ]; then
  php artisan db:seed --class=Database\\Seeders\\GameTopUpSeeder --force
fi

php artisan optimize
chown -R www-data:www-data "${APP_DIR}"
chmod 640 "${APP_DIR}/.env"

# ------------------------------------------------------------------------------
# 11. Aktifkan Nginx, Supervisor Queue Worker, Cron Scheduler, & Opsional SSL
# ------------------------------------------------------------------------------
echo "[11/11] Mengaktifkan Nginx, Supervisor Worker, & Cron Scheduler..."
sed "s/__DOMAIN__/${DOMAIN}/g" "${APP_DIR}/deploy/nginx/tomskyshop.conf" > /etc/nginx/sites-available/tomskyshop.conf
ln -sf /etc/nginx/sites-available/tomskyshop.conf /etc/nginx/sites-enabled/tomskyshop.conf
rm -f /etc/nginx/sites-enabled/default

nginx -t
systemctl reload nginx
systemctl reload php8.3-fpm

cp "${APP_DIR}/deploy/supervisor/tomskyshop-worker.conf" /etc/supervisor/conf.d/tomskyshop-worker.conf
supervisorctl reread
supervisorctl update
supervisorctl restart tomskyshop-worker:* || true

cat >/etc/cron.d/tomskyshop-scheduler <<EOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
* * * * * www-data cd ${APP_DIR} && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 /etc/cron.d/tomskyshop-scheduler

if [ "$ENABLE_SSL" = "true" ]; then
  if [ -n "$ADMIN_EMAIL" ]; then
    certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos -m "${ADMIN_EMAIL}" --redirect || true
  else
    certbot --nginx -d "${DOMAIN}" --register-unsafely-without-email --agree-tos --redirect || true
  fi
fi

PUBLIC_IPV4="$(curl -4 -fsSL https://ifconfig.me || hostname -I | awk '{print $1}')"

echo ""
echo "=================================================================="
echo " PROVISIONING SELESAI — TOMSKYSHOP PRODUCTION READY!"
echo "=================================================================="
echo " URL Aplikasi          : https://${DOMAIN}"
echo " IPv4 Publik Keluar    : ${PUBLIC_IPV4}  (Pastikan di Whitelist IP Digiflazz)"
echo " Lokasi Aplikasi       : ${APP_DIR}"
echo " File Env Produksi     : ${APP_DIR}/.env"
echo " Metode Bayar Aktif    : QRIS ShopeePay Only (DANA Sandbox & Simulator OFF)"
echo ""
echo " Langkah selanjutnya:"
echo "  1. Sambungkan domain ${DOMAIN} ke port 80 VPS di panel 'Port Forwarding & Domain'"
echo "  2. Isi DIGIFLAZZ_USERNAME & DIGIFLAZZ_API_KEY di ${APP_DIR}/.env lalu jalankan:"
echo "     cd ${APP_DIR} && sudo -u www-data php artisan optimize && sudo -u www-data php artisan digiflazz:sync-ml --margin=10"
echo "  3. Login Admin -> /admin/qris untuk mengisi QRIS Statis & Token ShopeePay Partner"
echo "=================================================================="
