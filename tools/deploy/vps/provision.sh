#!/usr/bin/env bash
# IRONWORKS.LK — prepare a NEW Ubuntu 24.04 LTS VPS once (IW-127, ADD-130). Run as root, ONLY after the owner has
# bought the VPS and approved this step:
#   sudo IW_DOMAINS="staging.ironworks.lk admin-staging.ironworks.lk" bash provision.sh
# What it does (and nothing else):
#   * security updates on, automatic security updates, firewall (only SSH 22, HTTP 80, HTTPS 443), fail2ban
#   * app user "ironworks" that can log in with the SAME SSH key as root; password logins off (root: key only)
#   * PHP 8.4 (FPM + CLI, needed extensions), PostgreSQL 17 listening on this machine only, nginx, certbot, supervisor
#   * database + user with a random password written to /home/ironworks/secrets/db.txt (600) — never printed
#   * the three PostgreSQL extensions the app needs (btree_gist, pg_trgm, citext), created as the database owner
#   * nginx site, queue worker (supervisor), cron (scheduler every minute, backup 02:00 Sri Lanka)
# Safe to run again: every step checks before it changes something.
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Run as root (sudo)."; exit 1; }
. /etc/os-release
[ "${ID:-}" = ubuntu ] && [ "${VERSION_ID:-}" = "24.04" ] || { echo "Needs Ubuntu 24.04 LTS (found ${PRETTY_NAME:-unknown})."; exit 1; }
DOMAINS="${IW_DOMAINS:?set IW_DOMAINS, e.g. IW_DOMAINS=\"staging.ironworks.lk admin-staging.ironworks.lk\"}"
U=ironworks; H=/home/$U; APP=$H/apps/ironworks; DB=ironworks; PHPV=8.4
export DEBIAN_FRONTEND=noninteractive

echo "== 1/9 system updates"
timedatectl set-timezone UTC
apt-get update -q && apt-get -yq upgrade
apt-get install -yq ca-certificates curl gnupg unzip acl ufw fail2ban unattended-upgrades software-properties-common \
  nginx supervisor certbot python3-certbot-nginx
dpkg-reconfigure -f noninteractive unattended-upgrades

echo "== 2/9 PHP $PHPV"
if ! apt-cache policy | grep -q ondrej/php; then add-apt-repository -y ppa:ondrej/php && apt-get update -q; fi
apt-get install -yq php$PHPV-fpm php$PHPV-cli php$PHPV-pgsql php$PHPV-mbstring php$PHPV-intl php$PHPV-gd php$PHPV-curl \
  php$PHPV-xml php$PHPV-zip php$PHPV-bcmath php$PHPV-opcache php$PHPV-readline
for ini in /etc/php/$PHPV/fpm/conf.d/90-ironworks.ini /etc/php/$PHPV/cli/conf.d/90-ironworks.ini; do
  printf 'upload_max_filesize=20M\npost_max_size=21M\nexpose_php=Off\ndate.timezone=UTC\n' > "$ini"
done

echo "== 3/9 PostgreSQL 17"
if [ ! -x /usr/lib/postgresql/17/bin/postgres ]; then
  apt-get install -yq postgresql-common
  /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y
  apt-get install -yq postgresql-17
fi
# Local connections only (the default). Never open 5432 in the firewall.
grep -q "^listen_addresses = 'localhost'" /etc/postgresql/17/main/postgresql.conf || \
  sed -i "s/^#\?listen_addresses.*/listen_addresses = 'localhost'/" /etc/postgresql/17/main/postgresql.conf
systemctl restart postgresql

echo "== 4/9 app user"
id $U >/dev/null 2>&1 || adduser --disabled-password --gecos "" $U
install -d -m 700 -o $U -g $U $H/.ssh $H/secrets $H/uploads $H/deploy
if [ -s /root/.ssh/authorized_keys ] && [ ! -s $H/.ssh/authorized_keys ]; then
  install -m 600 -o $U -g $U /root/.ssh/authorized_keys $H/.ssh/authorized_keys
fi

echo "== 5/9 database"
if [ ! -s $H/secrets/db.txt ]; then
  PW="$(openssl rand -hex 24)"
  sudo -u postgres psql -v ON_ERROR_STOP=1 -q -c "CREATE ROLE $U LOGIN PASSWORD '$PW'" 2>/dev/null || \
    sudo -u postgres psql -v ON_ERROR_STOP=1 -q -c "ALTER ROLE $U PASSWORD '$PW'"
  sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='$DB'" | grep -q 1 || sudo -u postgres createdb -O $U $DB
  umask 077; printf 'DB_HOST=127.0.0.1\nDB_PORT=5432\nDB_DATABASE=%s\nDB_USERNAME=%s\nDB_PASSWORD=%s\n' "$DB" "$U" "$PW" > $H/secrets/db.txt
  chown $U:$U $H/secrets/db.txt; chmod 600 $H/secrets/db.txt; unset PW
fi
for ext in btree_gist pg_trgm citext; do sudo -u postgres psql -q -d $DB -c "CREATE EXTENSION IF NOT EXISTS $ext"; done

echo "== 6/9 web server"
sed -i "s/^user = .*/user = $U/; s/^group = .*/group = $U/" /etc/php/$PHPV/fpm/pool.d/www.conf
sed -i "s/^user .*;/user $U;/" /etc/nginx/nginx.conf   # nginx reads only $APP/current/public (see site below)
cat > /etc/nginx/sites-available/ironworks <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAINS;
    root $APP/current/public;
    index index.php;
    client_max_body_size 21m;
    server_tokens off;
    add_header X-Content-Type-Options nosniff always;
    location ~ /\.(?!well-known) { deny all; }
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/ironworks /etc/nginx/sites-enabled/ironworks
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl restart php$PHPV-fpm nginx

echo "== 7/9 queue worker and cron"
cat > /etc/supervisor/conf.d/ironworks-queue.conf <<SUP
[program:ironworks-queue]
command=/usr/bin/php $APP/current/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
user=$U
autostart=true
autorestart=true
stopwaitsecs=60
stdout_logfile=$APP/shared/storage/logs/queue.log
redirect_stderr=true
SUP
sudo -u $U mkdir -p $APP/shared/storage/logs
supervisorctl reread >/dev/null && supervisorctl update >/dev/null || true
cat > /etc/cron.d/ironworks <<CRON
* * * * * $U cd $APP/current && php artisan schedule:run >> /dev/null 2>&1
30 20 * * * $U bash $H/deploy/backup.sh >> $APP/shared/storage/logs/backup.log 2>&1
CRON
chmod 644 /etc/cron.d/ironworks

echo "== 8/9 firewall and SSH"
ufw allow OpenSSH >/dev/null; ufw allow 'Nginx Full' >/dev/null; ufw --force enable >/dev/null
systemctl enable --now fail2ban >/dev/null
if [ -s $H/.ssh/authorized_keys ]; then
  printf 'PasswordAuthentication no\nKbdInteractiveAuthentication no\nPermitRootLogin prohibit-password\n' > /etc/ssh/sshd_config.d/90-ironworks.conf
  systemctl reload ssh
  echo "   SSH: key login only (passwords off). App work: ssh $U@<server IP>; server admin: ssh root@<server IP>"
else
  echo "   SSH NOT hardened: no key found for root. Add your public key to /root/.ssh/authorized_keys and run again."
fi

echo "== 9/9 done"
echo "Next (as $U): copy tools/deploy/server/*.sh to ~/deploy, bash ~/deploy/setup.sh, fill ~/apps/ironworks/shared/.env"
echo "  (database lines are in ~/secrets/db.txt), then deploy.sh. As root: certbot --nginx --redirect -d <each domain>,"
echo "  and after the first deploy: supervisorctl start ironworks-queue"
