#!/bin/bash
# Update the live site to the latest code on GitHub, on the branch this folder is on. Run as
# the site user, from anywhere:
#     bash ~/htdocs/wms.bizlabitsolutions.com/deploy.sh
#     BRANCH=main bash ~/htdocs/wms.bizlabitsolutions.com/deploy.sh    another branch
#
# Backs up the database first (docs/deploy/db-dump.sh), then: maintenance mode on, pull, PHP
# and JS packages, build, migrations and permissions, caches, workers restarted, maintenance
# mode off, then read-only checks. Nothing new on GitHub: stops without touching the site.
#
#     --no-backup   skip the backup (only when one was just taken)
#
# Stops on the first error. If it stopped after "Maintenance mode on", the site stays in
# maintenance mode: fix the cause and run this again, or `php artisan up`.

set -euo pipefail

SITE_DIR=${SITE_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}
BRANCH=${BRANCH:-}
BACKUP=1
for arg in "$@"; do
    case "$arg" in
        --no-backup) BACKUP=0 ;;
        *) echo "Unknown option: $arg" >&2; exit 1 ;;
    esac
done

# php 8.4 and node from the site user's ~/bin, when the server keeps them there.
export PATH="$HOME/bin:$PATH"

die() { echo "STOP: $*" >&2; exit 1; }
step() { echo; echo "==> $*"; }

cd "$SITE_DIR"
[ -f artisan ] && [ -f .env ] || die "$SITE_DIR is not the site folder (no artisan or .env)."
[ "$(id -u)" -ne 0 ] || die "run as the site user, not root (files would end up owned by root)."
[ -z "$(git status --porcelain --untracked-files=no)" ] || die "files were changed on this server (git status). Undo or commit them first."
# No BRANCH given: the branch this folder is on.
BRANCH=${BRANCH:-$(git rev-parse --abbrev-ref HEAD)}
[ "$BRANCH" != "HEAD" ] || die "this folder is not on a branch (detached HEAD). Run with BRANCH=<name>."

step "Checking GitHub"
git fetch --quiet origin "$BRANCH"
OLD=$(git rev-parse --short HEAD)
NEW=$(git rev-parse --short "origin/$BRANCH")
# Checked before maintenance mode, so a pull that cannot happen leaves the site up.
git merge-base --is-ancestor HEAD "origin/$BRANCH" || die "this folder has commits that origin/$BRANCH does not ($OLD is not behind $NEW). Is BRANCH right? Nothing was changed."
if [ "$OLD" = "$NEW" ] && [ ! -e storage/framework/down ]; then
    echo "Already up to date ($OLD). Nothing done."
    exit 0
fi
# Same code but still in maintenance mode: a run that stopped part way; finish it.
if [ "$OLD" = "$NEW" ]; then
    echo "Up to date, but the site is in maintenance mode: finishing the last deploy."
    BACKUP=0
fi
git log --oneline "HEAD..origin/$BRANCH"

if [ "$BACKUP" = 1 ]; then
    step "Backing up the database"
    SITE_DIR="$SITE_DIR" bash docs/deploy/db-dump.sh
fi

step "Maintenance mode on"
php artisan down --refresh=15
# From here, an error leaves the site in maintenance mode on purpose: half-updated code
# must not serve customers.
trap 'echo; echo "STOP: deploy failed. The site is still in maintenance mode. Fix it and run this again, or: php artisan up" >&2' ERR

step "Pulling $NEW"
git merge --ff-only --quiet "origin/$BRANCH"

step "PHP packages"
composer install --no-dev -o --no-interaction

step "Building pages"
if [ -s "$HOME/.nvm/nvm.sh" ]; then
    # shellcheck disable=SC1091
    source "$HOME/.nvm/nvm.sh"
fi
npm ci --no-audit --no-fund
npm run build

step "Migrations"
php artisan migrate --force
# Writes permissions the new code checks into the database.
php artisan warepro:sync-permissions

step "Caches"
php artisan optimize:clear
php artisan optimize

step "Restarting workers"
# Horizon is started again by its cron job within a minute (README, step 5). Does nothing
# when it is not running.
php artisan horizon:terminate

trap - ERR
step "Maintenance mode off"
php artisan up

step "Checks (read-only)"
# Every stock transaction balances and every cached balance matches the ledger. Changes
# nothing. A failure here does not undo the deploy.
php artisan warepro:verify-ledger || true

echo
echo "Deployed: $OLD -> $NEW"
