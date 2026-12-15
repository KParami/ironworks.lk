#!/usr/bin/env bash
# IRONWORKS.LK — first-time folder setup on the host (IW-008). Run once over SSH: bash setup.sh
# Creates ~/apps/ironworks/{releases,shared,backups} and the private storage folders. Touches nothing else.
set -euo pipefail
APP="${IRONWORKS_APP_DIR:-$HOME/apps/ironworks}"
umask 077
mkdir -p "$APP/releases" "$APP/backups" "$APP/shared/storage/app/private" "$APP/shared/storage/framework/cache/data" \
  "$APP/shared/storage/framework/sessions" "$APP/shared/storage/framework/views" "$APP/shared/storage/logs" "$HOME/secrets"
chmod 700 "$APP/shared" "$APP/backups" "$HOME/secrets"
if [ ! -f "$APP/shared/.env" ]; then
  echo "Next: upload backend/.env.production.example to $APP/shared/.env, fill it in, then: chmod 600 $APP/shared/.env"
else
  chmod 600 "$APP/shared/.env"; echo ".env found and locked (600)."
fi
echo "Folders ready under $APP"
