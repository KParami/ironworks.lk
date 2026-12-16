#!/usr/bin/env bash
# IRONWORKS.LK — install a release ZIP on the host (IW-008). Owner runs it over SSH ONLY after approving the deploy:
#   bash deploy.sh ~/uploads/ironworks-main-abc1234.zip <sha256 printed by build-release.ps1>
# Steps: check SHA-256 → unpack into a new release folder → link shared .env/storage → preflight (stops on FAIL)
# → backup → maintenance mode → migrate → caches → switch "current" → restart queue → leave maintenance mode.
set -euo pipefail
ZIP="${1:?usage: deploy.sh <release.zip> <sha256>}"; EXPECTED="${2:?give the SHA-256 printed by build-release.ps1}"
APP="${IRONWORKS_APP_DIR:-$HOME/apps/ironworks}"
[ -f "$APP/shared/.env" ] || { echo "Missing $APP/shared/.env — run setup.sh and fill the .env first."; exit 1; }
chmod 600 "$APP/shared/.env"
ACTUAL="$(sha256sum "$ZIP" | cut -d' ' -f1)"
if [ "$ACTUAL" != "$EXPECTED" ]; then echo "SHA-256 does not match — the upload is damaged or not ours. Stopped."; exit 1; fi
REL="$APP/releases/$(date -u +%Y%m%d_%H%M%S)"
mkdir -p "$REL" && unzip -q "$ZIP" -d "$REL"
rm -rf "$REL/storage" && ln -s "$APP/shared/storage" "$REL/storage"
ln -s "$APP/shared/.env" "$REL/.env"
cd "$REL"
php artisan ironworks:preflight || { echo "Preflight failed — nothing was switched. Fix the FAIL lines above."; exit 1; }
bash "$(dirname "$0")/backup.sh"
if [ -L "$APP/current" ]; then (cd "$APP/current" && php artisan down --retry=60 || true); fi
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
ln -sfn "$REL" "$APP/current.new" && mv -Tf "$APP/current.new" "$APP/current"
php artisan queue:restart
php artisan up
ls -1dt "$APP"/releases/*/ | tail -n +6 | xargs -r rm -rf   # keep the 5 newest releases
echo "Deployed $(basename "$REL"). Now run the smoke checks in docs/runbooks/DEPLOY_EXCLUSIVE_HOSTING.md §6."
