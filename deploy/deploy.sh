#!/usr/bin/env bash
# Update the server to the latest main (run as root on the server): bash /var/www/mangrovemap/deploy/deploy.sh
set -euo pipefail

APP_DIR=/var/www/mangrovemap
as_web() { sudo -u www-data -H "$@"; }

cd "$APP_DIR"
as_web php artisan down --retry=15 || true
trap 'as_web php artisan up' EXIT

as_web git pull --ff-only
as_web mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs storage/app/public storage/app/private
as_web composer install --no-dev --optimize-autoloader --no-interaction
as_web npm ci
as_web npm run build
if ! git diff --quiet HEAD@{1} HEAD -- ml/requirements.txt 2>/dev/null; then
    as_web ml/.venv/bin/pip install -r ml/requirements.txt
fi
as_web php artisan migrate --force
as_web php artisan optimize

# Workers keep the code they started with. The drone worker finishes its current job first
# (Supervisor's stopwaitsecs is above the job timeout).
as_web php artisan queue:restart
systemctl reload php8.3-fpm
echo "Deployed $(git log -1 --format='%h %s')"
