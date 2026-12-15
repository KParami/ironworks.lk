#!/usr/bin/env bash
# IRONWORKS.LK — go back to the previous release (IW-008). Code only: the database is NOT rolled back.
# If a migration must be undone, restore the backup taken just before the deploy (runbook §8) — never by hand.
set -euo pipefail
APP="${IRONWORKS_APP_DIR:-$HOME/apps/ironworks}"
NOW="$(readlink -f "$APP/current")"
PREV="$(ls -1dt "$APP"/releases/*/ | sed 's:/$::' | grep -vx "$NOW" | head -n1)"
[ -n "$PREV" ] || { echo "No older release to go back to."; exit 1; }
ln -sfn "$PREV" "$APP/current.new" && mv -Tf "$APP/current.new" "$APP/current"
cd "$APP/current" && php artisan config:cache && php artisan queue:restart && php artisan up
echo "Now serving $(basename "$PREV") (was $(basename "$NOW"))."
