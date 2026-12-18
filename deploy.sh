#!/usr/bin/env bash
# Update WarePro on the server after new code is pushed. Run from the app folder: ./deploy.sh
#
# Puts the site in maintenance mode, pulls the code, installs and builds, applies database
# changes, warms every cache, restarts the background workers, and brings the site back.
# If any step fails the script stops and the site is brought back up on the previous code.
set -euo pipefail
cd "$(dirname "$0")"

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }

if [ ! -f .env ]; then
    echo "No .env here. Copy .env.example to .env and fill it in first." >&2
    exit 1
fi

step "Maintenance mode (users see a short 'back soon' page)"
php artisan down --retry=15 || true
trap 'php artisan up >/dev/null 2>&1 || true' EXIT

step "Pulling the latest code"
git pull --ff-only

step "Installing PHP packages (no development tools, optimised class loading)"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

step "Building the screens"
npm ci --no-audit --no-fund
npm run build

step "Applying database changes"
php artisan migrate --force
php artisan warepro:sync-permissions

step "Caching settings, routes, views and events"
php artisan optimize

step "Restarting background workers"
# Horizon finishes its current jobs and its process manager starts it again on the new code.
php artisan horizon:terminate 2>/dev/null || php artisan queue:restart

step "Back online"
php artisan up
trap - EXIT

echo
echo "Deployed $(git log -1 --format='%h %s')"
