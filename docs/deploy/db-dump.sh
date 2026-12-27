#!/bin/bash
# Dump the WarePro database. deploy.sh runs it before every update; it can also run on its
# own or from cron. Run as the site user; reads the database login from .env.
#     bash ~/htdocs/wms.bizlabitsolutions.com/docs/deploy/db-dump.sh
#
# Writes storage/app/backups/<YYYY-MM-DD>/<database>-<HHMMSS>.sql.gz (DB_BACKUPS_PATH in
# .env if set), 14 days kept. Keep a copy of .env outside the server too.

set -euo pipefail

SITE_DIR=${SITE_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}
ENV="$SITE_DIR/.env"
KEEP_DAYS=${KEEP_DAYS:-14}
DAY=$(date +%F)
TIME=$(date +%H%M%S)

[ -f "$ENV" ] || { echo "STOP: no .env in $SITE_DIR." >&2; exit 1; }

env_get() {
    local v; v=$(grep -E "^$1=" "$2" | tail -n1 | cut -d= -f2-) || true
    v="${v%\"}"; v="${v#\"}"; v="${v%\'}"; v="${v#\'}"; printf '%s' "$v"
}
esc() { printf '%s' "$1" | sed 's/[\\"]/\\&/g'; }

OUT=$(env_get DB_BACKUPS_PATH "$ENV"); OUT=${OUT:-$SITE_DIR/storage/app/backups}
DB=$(env_get DB_DATABASE "$ENV")
HOST=$(env_get DB_HOST "$ENV"); HOST=${HOST:-127.0.0.1}
PORT=$(env_get DB_PORT "$ENV"); PORT=${PORT:-3306}
[ -n "$DB" ] || { echo "STOP: DB_DATABASE is not set in .env." >&2; exit 1; }

# The password goes in a private file, not on the command line where `ps` would show it.
TMP=$(mktemp -d); chmod 700 "$TMP"; trap 'rm -rf "$TMP"' EXIT
printf '[client]\nuser="%s"\npassword="%s"\nhost="%s"\nport=%s\n' \
    "$(esc "$(env_get DB_USERNAME "$ENV")")" "$(esc "$(env_get DB_PASSWORD "$ENV")")" "$HOST" "$PORT" > "$TMP/db.cnf"
chmod 600 "$TMP/db.cnf"

mkdir -p -m 700 "$OUT/$DAY"
FILE="$OUT/$DAY/$DB-$TIME.sql.gz"

# Written under a temporary name first: a dump that fails part way never looks like a backup.
mysqldump --defaults-extra-file="$TMP/db.cnf" --single-transaction --quick --triggers \
    --no-tablespaces "$DB" | gzip > "$FILE.part"
mv "$FILE.part" "$FILE"

find "$OUT" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +

echo "Backup: $FILE ($(du -h "$FILE" | cut -f1))"
