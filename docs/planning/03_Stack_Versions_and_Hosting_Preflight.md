# 03 — Supported Stack, Local Environment Check and Hosting Preflight (WP-00 / WP-01 / INF-01, INF-02)

Status: **Proposal — versions not final until preflight results are recorded in §5.**
Requirement IDs: ARC-01, TECH3-01, TECH3-02, SUR-05, INF-01…06, LA-01, WP-01, REL5-04.

> **What I could and could not inspect**
> - I could **not** inspect your repository (access denied) or your Windows PC (this session runs in a separate cloud workspace).
> - I **did** check the current official release information on 2026-12-06 (sources at the end).
> - So every check below is something **you run**, with what it does and what a good result looks like. Paste the outputs back to me and I will fill in §5.

---

## 1. Proposed version baseline (pin after preflight)

| Component | Proposed | Why | Verify by |
|---|---|---|---|
| PHP | **8.4.x** (min 8.3) | Laravel 13 requires PHP ≥ 8.3. 8.4 is widely offered by hosts and still in its security-support window. Use 8.5 only if the host offers it. | `php -v` locally and on host |
| Laravel | **13.x** (`laravel/framework ^13.0`) | Current major; bug fixes to Q3 2027, security to Q1 2028. Upgrade ticket planned for Laravel 14. | `php artisan --version` |
| Composer | 2.x latest | Dependency lock file (`composer.lock`) committed. | `composer --version` |
| PostgreSQL | **17** locally; host must be a community-supported major (15+) | Needs transactions, row locks, `EXCLUDE` constraints (`btree_gist`) for lease/rental non-overlap. PostGIS optional (not assumed). | `psql --version`; `SELECT version();` on host |
| Flutter | **3.50.x stable** (Nov 2026), Dart bundled | Current stable; pin exact version in `.fvmrc` / CI. | `flutter --version` |
| Android | Android Studio (latest stable), SDK Platform for Play's current target API (API 36 at time of writing), bundled JDK | Play requires a recent target API for new apps/updates. | `flutter doctor -v` |
| Node.js | 24 LTS — **local build tooling only** (Vite, Spectral) | Not a production runtime (SUR-05, TECH3-01). No dedicated IP purchase. | `node -v` |
| Git | Git for Windows, latest | | `git --version` |
| API tooling | OpenAPI 3.1, Spectral (lint), Postman | | `npx @stoplight/spectral-cli --version` |
| PHP test/analysis | Pest + PHPUnit, Larastan (PHPStan), Laravel Pint | | in CI |
| Mobile test/analysis | `flutter test`, `flutter analyze`, integration_test | | in CI |

**Not used in R1:** Redis (16 MB on plan is too small to rely on — use database cache/queue as ARC-04 allows), WebSockets, Node server, PostGIS (optional later), third-party ad SDKs.

## 2. Local Windows environment — read-only inspection

I prepared `tools/wp00/check-env.ps1`. It **only reads** version numbers and writes a report file next to it. It installs nothing and changes nothing.

### How to run it
1. Open **VS Code** → *Terminal* → *New Terminal* (PowerShell).
2. Go to the folder where you saved the repo, e.g.:
   ```powershell
   cd C:\Projects\ironworks.lk
   ```
   *What it does:* changes the current folder. *Verify:* the prompt shows that path.
3. Allow this one script to run in this terminal session only:
   ```powershell
   Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass
   ```
   *What it does:* lets PowerShell run local scripts **only until you close this terminal**. It does not change system settings. *Verify:* no error.
4. Run the check:
   ```powershell
   .\tools\wp00\check-env.ps1
   ```
   *What it does:* prints the versions of Git, PHP, Composer, PostgreSQL client, Node, Flutter, Java and Android SDK location, lists PHP extensions, and saves everything to `tools\wp00\env-report.txt`.
   *Verify:* the file `env-report.txt` exists. Lines marked `MISSING` show what still needs installing.
5. Send me `env-report.txt` (it contains no passwords; check before sharing).

### Individual commands (if you prefer to run them one by one)

| Command | What it shows | Good result |
|---|---|---|
| `git --version` | Git installed | `git version 2.x` |
| `php -v` | PHP version | `PHP 8.4.x` (or ≥ 8.3) |
| `php -m` | PHP extensions | includes `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `intl`, `bcmath`, `curl`, `fileinfo`, `gd` or `imagick`, `zip`, `sodium` |
| `composer --version` | Composer | `Composer version 2.x` |
| `psql --version` | PostgreSQL client | `psql (PostgreSQL) 17.x` |
| `node -v` | Node.js | `v24.x` |
| `flutter --version` | Flutter + Dart | `Flutter 3.50.x • channel stable` |
| `flutter doctor -v` | Android toolchain, licences, devices | green ✓ for Flutter, Android toolchain, VS Code; iOS shows ✗ on Windows (expected) |
| `java -version` | JDK (used by Android build) | the JDK bundled with Android Studio |

### Install guidance (only when you decide to — WP-01, after WP-00 approval)
- PHP on Windows: download the *Non Thread Safe x64* zip from windows.php.net, extract to `C:\php`, add to PATH, enable extensions in `php.ini`. (Alternative: Laravel Herd for Windows.)
- PostgreSQL: EDB Windows installer; remember the `postgres` password; keep it out of Git.
- Flutter: follow docs.flutter.dev → Get started → Windows → Android; then `flutter doctor --android-licenses`.
- Every install is your action on your PC; I will not ask you to run installers you have not approved.

## 3. Hosting preflight on Exclusive Hosting (Multi-Exclusive plan) — INF-01 / INF-02

### 3.1 What the public plan page advertises (checked 2026-12-06) — *not guaranteed capacity*
PostgreSQL (5 databases), MySQL, 16 MB Redis, 1 Supervisor process, optional SSH, 5 cron jobs, "unlimited" disk/traffic, daily browsable backups, optional dedicated IP. PHP versions, PostgreSQL version, cron frequency, CPU/RAM/inode limits, Composer and Node are **not stated**. Each of these must be confirmed in writing.

### 3.2 Support ticket to send (copy, paste, send from your hosting account)

> Subject: Technical requirements check for Laravel 13 + PostgreSQL application (Multi-Exclusive)
>
> Hello, before deploying we need written confirmation of the following for our account:
> 1. Available PHP versions (CLI and web) — is PHP 8.4 (or 8.5) available? Can CLI and web use the same version?
> 2. PostgreSQL server major version; can we enable extensions `btree_gist`, `pgcrypto`, `citext`, `pg_trgm`? Is PostGIS available? Max connections per database?
> 3. SSH access with Composer 2 and `php artisan` from CLI?
> 4. Cron: minimum interval (we need every 1 minute) and maximum run time.
> 5. Supervisor: can we run one long-running `php artisan queue:work` process? Restart policy, memory limit?
> 6. CPU, RAM, process count, inode and I/O limits for the plan.
> 7. Outbound HTTPS to third-party APIs (SMS, Firebase Cloud Messaging, payment/sandbox) — any firewall restrictions?
> 8. Can the web document root of each subdomain point to a `public/` folder, with application files outside the web root?
> 9. Free TLS (Let's Encrypt) for ironworks.lk, api., admin., portal., staging. subdomains, with auto-renewal?
> 10. Backups: retention period, can we restore a single database ourselves, and where is the data centre located (country)?
> 11. Upload size limit (`upload_max_filesize`, `post_max_size`) and `max_execution_time` — can we change them per site?
> 12. Is ClamAV (or another malware scanner) available from PHP/CLI?
> Thank you.

### 3.3 Hands-on preflight (only after you approve OD-03)

These run on a **throwaway staging subdomain** with no real data. Nothing here is a production deployment.

| Step | Command (over SSH) | What it does | Pass when |
|---|---|---|---|
| P-1 | `php -v` and `php -m` | Shows host PHP version and extensions | ≥ 8.3, all extensions in §2 present |
| P-2 | `composer --version` | Composer available on host | 2.x |
| P-3 | `psql "host=… dbname=… user=…" -c "select version();"` | Connects to the hosting PostgreSQL | Version 15+ |
| P-4 | `psql … -c "create extension if not exists btree_gist;"` | Checks the extension needed for non-overlap constraints | No permission error (else we use locking-only fallback, recorded in ADR) |
| P-5 | Deploy the empty Laravel skeleton (IW-005) to `staging` and run `php artisan migrate --force` | Proves migrations run on an empty DB | Exit code 0 |
| P-6 | `php artisan test --filter=Preflight` (tests from IW-005) | Transaction + `SELECT … FOR UPDATE` concurrency test, decimal money, UTC timestamps | All pass |
| P-7 | Configure cron `* * * * * php /path/artisan schedule:run` | Proves scheduler runs every minute | `schedule_heartbeats` table updates each minute for 30 min |
| P-8 | Supervisor `queue:work` | Proves background worker | Test job processed; retry after forced failure |
| P-9 | `php artisan preflight:outbound` (IW-005) | HTTPS calls to sandbox endpoints | 200 responses; TLS verified |
| P-10 | Private file test | File stored outside web root, served only by signed URL that expires | Direct URL = 404; expired signed URL = 403 |
| P-11 | Security headers / exposure | `curl -I https://staging…/.env`, `/.git/config`, `/storage/` | 403/404 for all |
| P-12 | Backup + restore drill | `pg_dump` → restore into a second DB → row counts match | Restore succeeds; time recorded |
| P-13 | Light load test (from your PC, k6 or similar) | 50 virtual users, read endpoints | p95 < 800 ms, error rate < 1 % (INF-04) |

**Exit criteria (INF-02):** if P-3/P-4/P-5/P-7/P-8/P-10/P-12 fail, that environment cannot host the affected features; we record the result and you decide on a VPS/cloud move (a purchase that needs your explicit approval).

## 4. Domain plan (ARC-02, SUR-01…05)

| Hostname | Purpose | Indexing |
|---|---|---|
| `ironworks.lk` | Public website (Laravel SSR) | Indexed (public listings only) |
| `api.ironworks.lk` | REST API `/api/v1` | noindex |
| `admin.ironworks.lk` | Staff console (separate guard + MFA) | noindex, IP allowlist optional |
| `portal.ironworks.lk` | Provider/business workspace | noindex |
| `staging.ironworks.lk` (+ `api-staging…`) | Protected staging (HTTP auth + separate DB/keys) | noindex, password protected |

## 5. Results log (to be filled from your outputs)

| Check | Local result | Host result | Date | Pass/Fail |
|---|---|---|---|---|
| PHP version / extensions | 8.4 | 8.4 for web and CLI (set account-wide, or `/usr/local/php8.4/bin/php`) — support ticket | 2026-12-17 | Pass |
| PostgreSQL version / extensions | 16 | **9.6.24** (security support ended Nov 2021); btree_gist/pg_trgm/citext available but not installed; `CREATE EXTENSION` → "must be superuser"; host: version and extensions cannot be changed | 2026-12-17 | **Fail** — use a separate PostgreSQL 15+ (owner decision pending, ADD-128) |
| Composer | 2.x | 2.7.7 — support ticket | 2026-12-17 | Pass |
| Flutter doctor | | n/a | | |
| Cron 1-min / Supervisor | n/a | Every minute allowed; Supervisor allowed; 500 processes, 2 GB RAM | 2026-12-17 | Pass |
| Outbound HTTPS | n/a | Managed in the panel (Outgoing connections): add app.notify.lk, fcm.googleapis.com, oauth2.googleapis.com (+ the database host) | 2026-12-17 | Owner action |
| Private files / exposure | | | | |
| Restore drill | | | | |
| Load (50 VU) | n/a | | | |

Other host answers (2026-12-17): symlinks need SSH (SSH is a paid add-on); Let's Encrypt renews automatically; backups kept 30 days, databases restored only by the host; **data centre in the US** (owner to check cross-border transfer with the lawyer under the PDPA); upload limits set per PHP version in the panel; **no malware scanner** (image-only uploads through the `images` scanner, other files stay off).

## Sources checked on 2026-12-06
- Laravel 13 release notes (PHP 8.3 minimum; support window) — laravel.com/docs/13.x/releases
- Flutter release history (3.50 released 11 Nov 2026) — docs.flutter.dev/release/whats-new
- Exclusive Hosting Multi-Exclusive plan page — exclusivehosting.net/hosting/multi-exclusive-plan/
- PHP supported versions: verify at php.net/supported-versions.php before pinning
- PostgreSQL versioning policy: verify at postgresql.org/support/versioning/ before pinning
