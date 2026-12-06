# IW-003 — Local setup on Windows + generating the app skeletons

Requirement IDs: WP-01, LA-01, TECH3-02, IW-005, IW-006 (generation step).
Who runs this: **the owner, on the Windows PC.** (Claude's workspace cannot download Composer or Flutter packages, so the official generators must run on your PC. After that, CI on GitHub runs the tests.)

Every command below says **what it does** and **how you check it worked**. Run commands in **VS Code → Terminal → New Terminal (PowerShell)**. If a check fails, stop and send me the output.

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
| A7 | **Android Studio** (latest stable) → first launch installs Android SDK; then *More Actions → SDK Manager* → install the latest Android SDK Platform, Command-line Tools, Build-Tools; *Virtual Device Manager* → create a Pixel phone emulator | Android builds and emulator | Emulator starts and shows an Android home screen |
| A8 | **Flutter 3.50.x stable** — docs.flutter.dev → Get started → Windows → Android. Extract to `C:\dev\flutter` (not inside Program Files), add `C:\dev\flutter\bin` to Path | Mobile app SDK | `flutter --version` → `Flutter 3.50.x • channel stable` |
| A9 | `flutter doctor --android-licenses` → press `y` for each | Accepts Android SDK licences | No error |
| A10 | `flutter doctor -v` | Full health check | ✓ for Flutter, Windows Version, Android toolchain, Android Studio, VS Code, Connected device. ✗ for Xcode/iOS is **expected on Windows**. |
| A11 | VS Code extensions: *PHP Intelephense*, *Laravel* (official), *Flutter*, *Dart*, *EditorConfig*, *YAML*, *GitLens* (optional) | Editing support | Extensions panel shows them installed |
| A12 | Run `tools\wp00\check-env.ps1` (see docs/planning/03 §2) | Confirms everything at once | `tools\wp00\env-report.txt` has no `MISSING` lines |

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

## Part D — Generate the backend skeleton (IW-005 step 1)

```powershell
git switch -c feature/IW-005-backend-skeleton
composer create-project laravel/laravel backend "^13.0"
```
- First line creates the ticket branch. **Check:** VS Code bottom-left shows the branch.
- Second line downloads the official Laravel 13 starter into `backend\`. **Check:** `backend\artisan` exists and `cd backend; php artisan --version` prints `Laravel Framework 13.x`.

Create a local database (replace `CHOOSE-A-LOCAL-PASSWORD` with your own local-only password):
```powershell
psql -U postgres -c "CREATE USER ironworks WITH PASSWORD 'CHOOSE-A-LOCAL-PASSWORD';"
psql -U postgres -c "CREATE DATABASE ironworks_local OWNER ironworks;"
psql -U postgres -d ironworks_local -c "CREATE EXTENSION IF NOT EXISTS btree_gist; CREATE EXTENSION IF NOT EXISTS pg_trgm; CREATE EXTENSION IF NOT EXISTS citext;"
```
- Creates a database user, a database, and the three extensions our constraints and search use (ADR-002). **Check:** each command prints `CREATE ROLE`, `CREATE DATABASE`, `CREATE EXTENSION`.

Edit `backend\.env` (this file is ignored by Git — it stays on your PC). Laravel starts with `DB_CONNECTION=sqlite` and the other `DB_` lines commented with `#`: change and un-comment them so they read:
```
APP_NAME="IRONWORKS.LK"
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=ironworks_local
DB_USERNAME=ironworks
DB_PASSWORD=CHOOSE-A-LOCAL-PASSWORD
```
Then:
```powershell
cd backend
php artisan migrate
php artisan test
php artisan serve
```
- `migrate` creates Laravel's starter tables in PostgreSQL. **Check:** lines ending in `DONE`.
- `test` runs the starter tests. **Check:** `Tests: 2 passed` (or similar, all green).
- `serve` starts a local web server. **Check:** open http://127.0.0.1:8000 (Laravel page) and http://127.0.0.1:8000/up (health page). Press `Ctrl+C` to stop.

## Part E — Generate the mobile skeleton (IW-006 step 1)

```powershell
cd C:\Projects\ironworks.lk
flutter create --org lk.ironworks --project-name ironworks_app --platforms android,ios mobile
cd mobile
flutter test
flutter run
```
- `flutter create` makes the official Flutter starter in `mobile\` with Android package `lk.ironworks.ironworks_app` (final package name is an owner decision before store submission). **Check:** `mobile\pubspec.yaml` exists.
- `flutter test` runs the starter test. **Check:** `All tests passed!`
- `flutter run` (with the emulator open) installs the app. **Check:** the counter demo appears on the emulator. Press `q` to quit.

## Part F — Commit and push the skeletons

```powershell
cd C:\Projects\ironworks.lk
git status
git add backend mobile
git commit -m "IW-005/IW-006: official Laravel 13 and Flutter starters (unmodified)"
git push -u origin feature/IW-005-backend-skeleton
```
- `git status` — **check** that `backend\.env` is **not** listed (it must be ignored). If it is listed, stop and tell me.
- `git add` / `commit` / `push` upload the starters on the ticket branch. **Check:** GitHub shows the branch; the *Actions* tab starts `backend` and `mobile` workflows.

Tell me when this is pushed. I will then build on top of it: module folders, health/preflight tests, error format, actor-context middleware, localisation files and theme (rest of IW-005/IW-006), and open the Pull Request for your review.

## Troubleshooting
| Symptom | Fix |
|---|---|
| `'php' is not recognized` | Path not updated → close and reopen VS Code after editing Path |
| `could not find driver` on migrate | `extension=pdo_pgsql` not enabled in `C:\php\php.ini` |
| `password authentication failed` | Password in `.env` differs from the one in `CREATE USER` |
| `flutter doctor` Android licence errors | Re-run `flutter doctor --android-licenses` |
| Emulator very slow | Enable virtualization in BIOS; use an x86_64 system image |
