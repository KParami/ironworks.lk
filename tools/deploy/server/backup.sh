#!/usr/bin/env bash
# IRONWORKS.LK — database + private files backup (IW-008). Run by cron daily and by deploy.sh before every migration.
# Keeps 14 days. Files are chmod 600. The password is read from shared/.env and passed only in this process's environment.
set -euo pipefail
APP="${IRONWORKS_APP_DIR:-$HOME/apps/ironworks}"
ENV="$APP/shared/.env"
get() { grep -E "^$1=" "$ENV" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
umask 077
STAMP="$(date -u +%Y%m%d_%H%M%S)"
OUT="$APP/backups"
PGPASSWORD="$(get DB_PASSWORD)" pg_dump -Fc --no-owner -h "$(get DB_HOST)" -p "$(get DB_PORT)" -U "$(get DB_USERNAME)" -d "$(get DB_DATABASE)" -f "$OUT/db_$STAMP.dump"
tar -czf "$OUT/files_$STAMP.tar.gz" -C "$APP/shared/storage/app" private
find "$OUT" -type f \( -name 'db_*.dump' -o -name 'files_*.tar.gz' \) -mtime +14 -delete
echo "Backup written: $OUT/db_$STAMP.dump and files_$STAMP.tar.gz"
