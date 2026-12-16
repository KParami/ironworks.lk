# Deploying IRONWORKS.LK on Exclusive Hosting (Multi-Exclusive, Hepsia panel) — IW-008

**Who does what:** the owner clicks in the hosting panel and runs the commands; Claude prepared the scripts and checks the
output. **Nothing here runs without the owner's written approval** (CLAUDE.md §5). No password, key or `.env` content is
ever sent to Claude, put in Git, emailed or pasted into a chat.

Order: **staging first** (`staging.ironworks.lk`, no real users), then production after staging has passed §6 and the owner
approves the launch.

## 0. What the plan gives (public plan page, checked 2026-12-15 — not a written promise)
Hepsia control panel, Apache, "PHP 8 support" (exact version not stated), 5 PostgreSQL databases, 5 cron jobs,
1 Supervisor process, Let's Encrypt SSL, daily browsable backups, **SSH is an optional add-on**.
Unknown until support answers in writing: PHP **8.4** for web *and* command line, PostgreSQL version and the
`btree_gist` extension, Composer, `pg_dump`, cron every minute, outbound HTTPS. The support ticket text is in
`docs/planning/03` §3.2 — send it first.

**SSH is needed** for these scripts (migrations, caches, queue). Enabling the SSH add-on is a purchase → owner decision.
Without SSH this app cannot be installed safely on this plan.

## 1. Panel set-up (once)
1. **Subdomains:** Hepsia → Domains → Subdomains: `staging`, `admin`, (`api` only if the app is pointed there later).
2. **PostgreSQL:** Hepsia → Databases → PostgreSQL → new database + user for staging (later another for production).
   Ask support to enable `btree_gist` if `php artisan ironworks:preflight` says it is missing.
3. **SSL:** Hepsia → SSL → Let's Encrypt for `ironworks.lk`, `www`, `admin`, `staging`. Auto-renew on.
4. **Email:** Hepsia → Email → mailbox `no-reply@ironworks.lk` (used for notices). Note its SMTP host and port.
5. **SSH:** after the add-on is active, add your SSH key (Hepsia → SSH). Test from Windows: `ssh USER@HOST "php -v"`.

## 2. Build the release on your PC (Windows)
```
cd /d E:\Projects\ironworks.lk
git pull
powershell -ExecutionPolicy Bypass -File tools\deploy\build-release.ps1 -Ref main
```
What it does: takes only the files Git tracks under `backend/`, installs the PHP libraries without the test tools,
removes tests, and makes `dist\ironworks-main-<commit>.zip`. It prints a **SHA-256** — copy it.
Check: the ZIP exists and the SHA-256 line is printed. Nothing is uploaded.

## 3. First time on the server
Upload `tools/deploy/server/*.sh` to `~/deploy/` and the ZIP to `~/uploads/` (Hepsia File Manager or `scp`). Then over SSH:
```
bash ~/deploy/setup.sh
```
Creates `~/apps/ironworks/{releases,shared,backups}` and `~/secrets` (private, 700). Then upload
`backend/.env.production.example` as `~/apps/ironworks/shared/.env` and fill it **on the server**:
- `APP_KEY`: run `php -r "echo 'base64:'.base64_encode(random_bytes(32));"` and paste the result.
- `IRONWORKS_LOOKUP_KEY`: run `php -r "echo bin2hex(random_bytes(32));"`. Keep a sealed paper copy of both — losing
  them makes existing data unreadable.
- Database, mailbox and (for staging) `APP_ENV=staging`, `APP_URL=https://staging.ironworks.lk`.
- `IRONWORKS_TEST_OTP` stays **empty**. Then `chmod 600 ~/apps/ironworks/shared/.env`.

**Web folder:** make the subdomain's web folder point at `~/apps/ironworks/current/public`. In Hepsia the folder for a
subdomain is fixed (e.g. `~/www/staging.ironworks.lk`), so replace it with a link once, over SSH:
`mv ~/www/staging.ironworks.lk ~/www/staging.ironworks.lk.old && ln -s ~/apps/ironworks/current/public ~/www/staging.ironworks.lk`
(ask support if the panel refuses links — the app files must stay **outside** the web folder).

## 4. Deploy (every release)
```
bash ~/deploy/deploy.sh ~/uploads/ironworks-main-<commit>.zip <SHA-256>
```
It stops by itself if: the SHA-256 differs, the `.env` is missing, or **preflight** reports a FAIL (PHP version or
extension, database locking, https address, test code left on, no SMS provider in production…). Then it backs up the
database and private files, puts the site in maintenance, runs migrations, builds caches, switches to the new release,
restarts the queue and opens the site again. It keeps the 5 newest releases.

## 5. Cron jobs (Hepsia → Cron Jobs; the plan allows 5)
```
* * * * *  cd ~/apps/ironworks/current && php artisan schedule:run >> /dev/null 2>&1
* * * * *  cd ~/apps/ironworks/current && php artisan queue:work database --stop-when-empty --max-time=50 >> /dev/null 2>&1
30 20 * * * bash ~/deploy/backup.sh >> ~/apps/ironworks/shared/storage/logs/backup.log 2>&1
```
(20:30 UTC = 02:00 Sri Lanka.)
**Staging with the free Neon database (ADD-129):** use `*/15 * * * *` instead of `* * * * *` for the first two lines, so
the database can sleep between runs and stays inside the free allowance. Every scheduled task starts on minute 0, 15,
30 or 45 (checked by `tests/Feature/ScheduleGridTest.php`), so nothing is skipped; push and email notices go out up to
15 minutes late on staging. Sign-in codes are not queued and go out at once. Production keeps every minute. If the one Supervisor slot is used for `queue:work` (see `infra/hosting/exclusive`),
drop the second line. If cron cannot run every minute, tell Claude: the schedule must be changed, not ignored.

## 6. Smoke checks after each deploy (5 minutes)
1. `https://staging.ironworks.lk` opens with the padlock; `/.env`, `/.git/config`, `/storage/` give 403/404.
2. Switch language EN / සිං / தமி.
3. Admin: make your staff account `php artisan ironworks:staff-create you@… --name="…" --role=super_admin`,
   sign in at `https://admin.…`, set up the authenticator, keep the recovery codes.
4. With no SMS provider, phone sign-in must say it is unavailable (never accept a fixed code).
5. `php artisan ironworks:preflight` → no FAIL. Paste the result into `docs/planning/03` §5.

## 7. Roll back (code only)
```
bash ~/deploy/rollback.sh
```
Points the site to the previous release. The database is **not** changed.

## 8. Restore (only with Claude or a developer on the call)
1. `php artisan down`
2. Restore into a **new empty** database first and check it:
   `pg_restore --no-owner -d <new_db> ~/apps/ironworks/backups/db_<time>.dump`
3. Point `.env` at it, `php artisan config:cache`, check the site, then `php artisan up`.
Never restore over the live database without a fresh backup of it.

## 9. Never
Put the `.env`, `fcm.json`, backups or keys inside `~/www`; turn on `APP_DEBUG` in production; set
`IRONWORKS_TEST_OTP` on a server; run `migrate:fresh`, `db:wipe` or `ironworks:demo-data` on a server
(demo data refuses outside laptops anyway).
