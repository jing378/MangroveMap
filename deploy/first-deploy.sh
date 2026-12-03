#!/usr/bin/env bash
# First install of the MangroveMap code on a server prepared by setup-server.sh (run as root).
# Copy the AI weights to /root/models/ first (deploy/README.md), then:
#   APP_URL=https://your.domain bash /root/first-deploy.sh
set -euo pipefail

APP_DIR=/var/www/mangrovemap
REPO=https://github.com/jing378/MangroveMap.git
SECRETS=/root/mangrovemap-secrets.txt
APP_URL=${APP_URL:-http://$(curl -fsS https://api.ipify.org || hostname -I | awk '{print $1}')}

log() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
as_web() { sudo -u www-data -H "$@"; }

[ "$(id -u)" = 0 ] || { echo "Run as root."; exit 1; }
[ -f "$SECRETS" ] || { echo "Run setup-server.sh first."; exit 1; }
# shellcheck disable=SC1090
source "$SECRETS"

log "Code"
if [ ! -d "$APP_DIR/.git" ]; then
    as_web git clone "$REPO" "$APP_DIR"
else
    as_web git -C "$APP_DIR" pull --ff-only
fi
cd "$APP_DIR"
git config --global --add safe.directory "$APP_DIR"
# Not in the repository (their .gitignore placeholders are missing), but Laravel needs them.
as_web mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs storage/app/public storage/app/private

log ".env"
# Replace (or add) one setting; the value is written as-is, so quotes and symbols survive.
set_env() {
    local key=$1 value=$2
    grep -v -E "^#?[[:space:]]*$key=" .env > .env.tmp || true
    printf '%s=%s\n' "$key" "$value" >> .env.tmp
    cat .env.tmp > .env && rm .env.tmp
}
if [ ! -f .env ]; then
    as_web cp .env.example .env
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "$APP_URL"
    set_env LOG_LEVEL warning
    set_env DB_CONNECTION mysql
    set_env DB_HOST 127.0.0.1
    set_env DB_PORT 3306
    set_env DB_DATABASE "$DB_DATABASE"
    set_env DB_USERNAME "$DB_USERNAME"
    set_env DB_PASSWORD "$DB_PASSWORD"
    set_env SESSION_DRIVER database
    set_env QUEUE_CONNECTION database
    set_env CACHE_STORE database
    set_env GDAL_PYTHON /usr/bin/python3
    set_env ML_PYTHON "$APP_DIR/ml/.venv/bin/python"
    set_env GDAL_TILE_PROCESSES 2
    set_env GDAL_QUEUE_RETRY_AFTER 7260
    set_env SUPER_ADMIN_ENABLED false
fi
# Settings carried over from the local .env (mail, Roboflow, VAPID, AI models), see deploy/README.md.
if [ -f /root/env.carry ]; then
    while IFS= read -r line || [ -n "$line" ]; do
        line=${line%$'\r'}
        [[ "$line" =~ ^[A-Z_][A-Z0-9_]*= ]] || continue
        set_env "${line%%=*}" "${line#*=}"
    done < /root/env.carry
    rm /root/env.carry
fi
chown www-data:www-data .env
chmod 640 .env

log "PHP packages"
as_web composer install --no-dev --optimize-autoloader --no-interaction

log "Front-end build"
as_web npm ci
as_web npm run build

log "Python venv for the ML scripts (CPU-only PyTorch)"
if [ ! -x ml/.venv/bin/python ]; then
    as_web python3 -m venv ml/.venv
fi
as_web ml/.venv/bin/pip install --upgrade pip
as_web ml/.venv/bin/pip install torch torchvision --index-url https://download.pytorch.org/whl/cpu
as_web ml/.venv/bin/pip install -r ml/requirements.txt

log "AI weights"
mkdir -p ml/models
if compgen -G "/root/models/*" > /dev/null; then
    cp -n /root/models/* ml/models/
fi
chown -R www-data:www-data ml/models
ls -lh ml/models

log "Laravel"
grep -q '^APP_KEY=base64:' .env || as_web php artisan key:generate --force
as_web php artisan storage:link || true
as_web php artisan migrate --force
as_web php artisan optimize

log "Permissions"
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

log "Start the queue workers"
supervisorctl reread
supervisorctl update
supervisorctl status

log "Done: open $APP_URL"
echo "Next: php artisan boundaries:import --path=<geojson>, map:sync-place-labels, users:make-super-admin <email>."
