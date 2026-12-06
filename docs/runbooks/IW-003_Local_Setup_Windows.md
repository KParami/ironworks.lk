# IW-003 — Local setup on Windows (to run and check IRONWORKS.LK on your own PC)

Requirement IDs: WP-01, LA-01, TECH3-02. Updated 2026-12-06 after ADD-03/ADD-10.

**Do you need this?** Not to let Claude keep building — Claude writes the code and GitHub CI tests it. You need this to **see and try the system on your own PC** before it goes to staging, and to review Pull Requests properly. Flutter and Android Studio are **not** needed while ADD-03 (PWA + Play Store) is in force.

Every command says **what it does** and **how you check it worked**. Use **VS Code → Terminal → New Terminal (PowerShell)**. If a check fails, stop and send me the output.

---

## Part A — Install tools (once)

| # | Install | Why | Check |
|---|---|---|---|
| A1 | **Git for Windows** (git-scm.com) — accept defaults | Version control | `git --version` → `git version 2.x` |
| A2 | **PHP 8.4 x64 Non Thread Safe** zip from windows.php.net → extract to `C:\php` → add `C:\php` to *Path* (Start → "Edit the system environment variables" → Environment Variables → Path → New) | Runs Laravel | Open a **new** terminal: `php -v` → `PHP 8.4.x` |
| A3 | In `C:\php` copy `php.ini-development` to `php.ini`, open it and remove the `;` in front of: `extension_dir = "ext"`, `extension=curl`, `extension=fileinfo`, `extension=gd`, `extension=intl`, `extension=mbstring`, `extension=openssl`, `extension=pdo_pgsql`, `extension=pgsql`, `extension=sodium`, `extension=zip` | Laravel and PostgreSQL need these | `php -m` lists all of them |
| A4 | **Composer** (getcomposer.org → Composer-Setup.exe, choose `C:\php\php.exe`) | PHP package manager | `composer --version` → `Composer version 2.x` |
| A5 | **PostgreSQL 17** (EDB Windows installer). Remember the `postgres` password — keep it in a password manager, never in Git. Tick "Command Line Tools". Add `C:\Program Files\PostgreSQL\17\bin` to Path | Database | `psql --version` → `psql (PostgreSQL) 17.x` |
| A6 | **Node.js 24 LTS** (nodejs.org) | Only for building CSS/JS assets and API linting — not a server | `node -v` → `v24.x` |
| A7 | VS Code extensions: *PHP Intelephense*, *Laravel* (official), *EditorConfig*, *YAML*, *GitLens* (optional) | Editing support | Extensions panel shows them installed |
| A8 | Run `tools\wp00\check-env.ps1` (see docs/planning/03 §2) | Confirms everything at once | Git, PHP, Composer, psql present (Flutter/Java lines may say MISSING — fine under ADD-03) |

## Part B — GitHub settings (once, in the browser)

| # | Where | What | Why |
|---|---|---|---|
| B1 | github.com → your profile → Settings → Password and authentication | Turn on **two-factor authentication** | Protects the source code (ARC-05) |
| B2 | Repo `ironworks.lk` → Settings → General → *Pull Requests* | Allow **squash merging**; tick "Automatically delete head branches" | Clean history |
| B3 | Repo → Settings → **Rules → Rulesets** → New branch ruleset → target `main` | Require a pull request before merging; Require status checks to pass (add `security / secrets`, later `backend / test`, `mobile / analyze-test`, `api-contract / lint` once they have run once); Block force pushes; Restrict deletions | Nothing reaches `main` without review and green CI (DEV3-01) |
| B4 | Repo → Settings → Code security | Turn on **Dependabot alerts**, **Dependabot security updates**, **Secret scanning** and **Push protection** where available for your plan | Catches leaked keys and vulnerable packages |
| B5 | Repo → Settings → Actions → General | "Allow all actions" is fine for now; Workflow permissions = **Read repository contents** | CI has the least access it needs |

Note: private-repo GitHub Actions minutes have a free monthly quota on your plan; check *Settings → Billing* if usage grows (doc 11, X-18).

## Part C — Get the code

```powershell
cd C:\Projects
git clone https://github.com/KParami/ironworks.lk.git
cd ironworks.lk
git switch main
git pull
```
- `git clone` downloads the repository. **Check:** a folder `C:\Projects\ironworks.lk` exists.
- `git switch main` / `git pull` make sure you have the latest `main`. **Check:** "Already up to date" or a list of files.

## Part D — Run the backend locally (after the IW-005 Pull Request exists)

```powershell
git fetch origin
git switch feature/IW-005-backend-skeleton
cd backend
composer install
copy .env.example .env
php artisan key:generate
```
- `git fetch` / `git switch` download and open the ticket branch. **Check:** VS Code bottom-left shows the branch name.
- `composer install` downloads the exact library versions listed in `composer.lock`. **Check:** ends with `Generating optimized autoload files` and no red errors.
- `copy .env.example .env` creates your private settings file (Git ignores it). `key:generate` puts a random encryption key in it. **Check:** `.env` exists; `APP_KEY=base64:...` is filled.

Create a local database (replace `CHOOSE-A-LOCAL-PASSWORD` with your own local-only password):
```powershell
psql -U postgres -c "CREATE USER ironworks WITH PASSWORD 'CHOOSE-A-LOCAL-PASSWORD';"
psql -U postgres -c "CREATE DATABASE ironworks_local OWNER ironworks;"
psql -U postgres -d ironworks_local -c "CREATE EXTENSION IF NOT EXISTS btree_gist; CREATE EXTENSION IF NOT EXISTS pg_trgm; CREATE EXTENSION IF NOT EXISTS citext;"
```
- Creates a database user, a database, and the three extensions our rules and search use (ADR-002). **Check:** `CREATE ROLE`, `CREATE DATABASE`, `CREATE EXTENSION`.

Put the same password into `backend\.env` at `DB_PASSWORD=`, then:
```powershell
php artisan migrate
php artisan test
php artisan serve
```
- `migrate` creates the tables. **Check:** lines ending in `DONE`.
- `test` runs every automated test. **Check:** all green, `FAIL` count 0.
- `serve` starts a local server. **Check:** http://127.0.0.1:8000/api/v1/health shows `"status":"ok"`. Stop with `Ctrl+C`.

## Troubleshooting
| Symptom | Fix |
|---|---|
| `'php' is not recognized` | Path not updated → close and reopen VS Code after editing Path |
| `could not find driver` on migrate | `extension=pdo_pgsql` not enabled in `C:\php\php.ini` |
| `password authentication failed` | Password in `.env` differs from the one in `CREATE USER` |
| Many tests fail with 401/expired codes, or preflight says "Session time zone is UTC: FAIL" | Fixed in code (2026-12-06): every DB connection now uses UTC. Pull the latest branch. Your PostgreSQL may stay on Sri Lanka time. |
