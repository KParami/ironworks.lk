#!/usr/bin/env bash
# IRONWORKS.LK — make the server .env once (IW-127). Run on the VPS as the app user:
#   bash ~/deploy/make-env.sh staging        (or: production)
# Needs ~/deploy/.env.production.example (upload backend/.env.production.example) and ~/secrets/db.txt (provision.sh).
# Fills: environment, addresses, the local database, and two NEW random keys. Never prints a password or key.
# Refuses if the .env already exists — the keys must never be replaced on a running site (data would be unreadable).
set -euo pipefail
MODE="${1:?usage: make-env.sh staging|production}"
APP="${IRONWORKS_APP_DIR:-$HOME/apps/ironworks}"; ENV="$APP/shared/.env"; TPL="$HOME/deploy/.env.production.example"
case "$MODE" in
  staging)    URL=https://staging.ironworks.lk; ADMIN=admin-staging.ironworks.lk ;;
  production) URL=https://ironworks.lk;         ADMIN=admin.ironworks.lk ;;
  *) echo "Mode must be staging or production."; exit 1 ;;
esac
[ -f "$ENV" ] && { echo "$ENV already exists — not changed (keys must never be replaced)."; exit 1; }
[ -f "$TPL" ] || { echo "Upload backend/.env.production.example to $TPL first."; exit 1; }
[ -f "$HOME/secrets/db.txt" ] || { echo "Missing ~/secrets/db.txt — run provision.sh first."; exit 1; }
mkdir -p "$APP/shared"; umask 077
set_kv() { # key value — replaces the line KEY=... (value has no "|" or newline)
  grep -q "^$1=" "$ENV" && sed -i "s|^$1=.*|$1=$2|" "$ENV" || printf '%s=%s\n' "$1" "$2" >> "$ENV"
}
cp "$TPL" "$ENV"; chmod 600 "$ENV"
set_kv APP_ENV "$MODE"
set_kv APP_URL "$URL"
set_kv IRONWORKS_ADMIN_HOST "$ADMIN"
while IFS='=' read -r k v; do [ -n "$k" ] && set_kv "$k" "$v"; done < "$HOME/secrets/db.txt"
set_kv DB_SSLMODE prefer   # database is on this machine (localhost)
set_kv APP_KEY "base64:$(openssl rand -base64 32)"
set_kv IRONWORKS_LOOKUP_KEY "$(openssl rand -hex 32)"
set_kv IRONWORKS_TEST_OTP ""
echo "Made $ENV ($MODE, 600). Still to fill by hand with: nano $ENV"
grep -E '^[A-Z_]+=.*<' "$ENV" | cut -d= -f1 | sed 's/^/   /' || true
echo "Keep a sealed paper copy of APP_KEY and IRONWORKS_LOOKUP_KEY (view them with: grep -E '^(APP_KEY|IRONWORKS_LOOKUP_KEY)=' $ENV)."
