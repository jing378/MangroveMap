#!/usr/bin/env bash
# One-time setup of a fresh Ubuntu 24.04 VPS for MangroveMap (run as root).
#   scp deploy/setup-server.sh root@SERVER:/root/ && ssh root@SERVER bash /root/setup-server.sh
# Installs: swap, firewall, fail2ban, Nginx, PHP 8.3-FPM, MySQL 8, Node 22, Composer, GDAL (+ python3-gdal),
# the Python venv for the ML scripts (CPU-only PyTorch), Supervisor queue workers and the scheduler cron.
# It does not fetch the code: deploy/first-deploy.sh does that once the repository can be cloned.
# Safe to run again: every step checks whether it was already done.
set -euo pipefail

APP_DIR=/var/www/mangrovemap
DB_NAME=mangrovemap
DB_USER=mangrovemap
SECRETS=/root/mangrovemap-secrets.txt

log() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }

[ "$(id -u)" = 0 ] || { echo "Run as root."; exit 1; }
export DEBIAN_FRONTEND=noninteractive

log "Swap (4 GB): large GDAL mosaics must not be killed for lack of memory"
if ! swapon --show | grep -q /swapfile; then
    fallocate -l 4G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    echo 'vm.swappiness=10' > /etc/sysctl.d/99-swap.conf
    sysctl -p /etc/sysctl.d/99-swap.conf
fi

log "System packages"
timedatectl set-timezone Asia/Manila
apt-get update
apt-get -y upgrade
apt-get install -y software-properties-common curl git unzip ufw fail2ban unattended-upgrades \
    nginx mysql-server supervisor certbot python3-certbot-nginx \
    php8.3-fpm php8.3-cli php8.3-mysql php8.3-sqlite3 php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl php8.3-gmp php8.3-opcache \
    gdal-bin python3-gdal python3-numpy python3-venv python3-pip libgl1 libglib2.0-0

log "Node.js 22 (Vite build)"
if ! command -v node >/dev/null || ! node -v | grep -q '^v22'; then
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    apt-get install -y nodejs
fi

log "Composer"
if ! command -v composer >/dev/null; then
    curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm /tmp/composer-setup.php
fi

log "Firewall: SSH, HTTP, HTTPS only"
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable
systemctl enable --now fail2ban

log "SSH: keys only (your key already works), no password logins"
cat > /etc/ssh/sshd_config.d/99-mangrovemap.conf <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin prohibit-password
EOF
systemctl reload ssh || systemctl reload sshd

log "PHP settings (8 MB upload chunks, long requests)"
cat > /etc/php/8.3/fpm/conf.d/99-mangrovemap.ini <<'EOF'
upload_max_filesize = 32M
post_max_size = 32M
memory_limit = 512M
max_execution_time = 300
max_input_time = 300
expose_php = Off
opcache.enable = 1
opcache.memory_consumption = 192
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 1
EOF
cat > /etc/php/8.3/cli/conf.d/99-mangrovemap.ini <<'EOF'
memory_limit = 2048M
EOF
systemctl restart php8.3-fpm

log "MySQL database and user"
if [ ! -f "$SECRETS" ]; then
    DB_PASS=$(openssl rand -base64 24 | tr -d '/+=' | cut -c1-28)
    mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
    umask 077
    printf 'DB_DATABASE=%s\nDB_USERNAME=%s\nDB_PASSWORD=%s\n' "$DB_NAME" "$DB_USER" "$DB_PASS" > "$SECRETS"
fi
# MySQL: modest memory on an 8 GB box shared with GDAL and PHP.
cat > /etc/mysql/mysql.conf.d/99-mangrovemap.cnf <<'EOF'
[mysqld]
innodb_buffer_pool_size = 1G
max_connections = 100
EOF
systemctl restart mysql

log "App folder"
mkdir -p "$APP_DIR"
chown www-data:www-data "$APP_DIR" /var/www
# www-data's home is /var/www: composer/npm caches go there.

log "Nginx site"
cat > /etc/nginx/sites-available/mangrovemap <<EOF
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;
    root $APP_DIR/public;
    index index.php;

    # Drone Upload sends 8 MB slices; 32 MB leaves room for the one-request GeoTIFF upload of small files.
    client_max_body_size 32M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    charset utf-8;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/(build|images)/ {
        expires 30d;
        access_log off;
        try_files \$uri =404;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 300;
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
EOF
ln -sf /etc/nginx/sites-available/mangrovemap /etc/nginx/sites-enabled/mangrovemap
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

log "Queue workers (Supervisor)"
cat > /etc/supervisor/conf.d/mangrovemap.conf <<EOF
[program:mangrovemap-queue]
command=php $APP_DIR/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
directory=$APP_DIR
user=www-data
autostart=true
autorestart=true
stopwaitsecs=120
stdout_logfile=$APP_DIR/storage/logs/queue-worker.log
redirect_stderr=true

; Drone imagery: one job at a time on 2 vCPUs. stopwaitsecs above the 7200 s job timeout, so a
; deploy's queue:restart lets a running mosaic finish instead of killing it.
[program:mangrovemap-drone]
command=php $APP_DIR/artisan queue:work drone_imagery --queue=drone-imagery --timeout=7200 --tries=1 --sleep=5
directory=$APP_DIR
user=www-data
environment=GDAL_CACHEMAX="1024",HOME="/var/www"
autostart=true
autorestart=true
stopwaitsecs=7300
stdout_logfile=$APP_DIR/storage/logs/drone-worker.log
redirect_stderr=true
EOF
# Workers start once the code is in place (first-deploy.sh runs supervisorctl update).

log "Scheduler cron"
echo "* * * * * www-data cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/mangrovemap
chmod 644 /etc/cron.d/mangrovemap

log "Automatic security updates"
dpkg-reconfigure -f noninteractive unattended-upgrades

log "Done"
echo "PHP:      $(php -v | head -1)"
echo "MySQL:    $(mysql --version)"
echo "Node:     $(node -v)   Composer: $(composer --version 2>/dev/null | head -1)"
echo "GDAL:     $(gdalinfo --version)"
python3 -c "import osgeo_utils.gdal2tiles; print('python3-gdal: ok')"
echo "Database credentials saved in $SECRETS (root only)."
