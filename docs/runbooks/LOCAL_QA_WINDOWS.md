# Local QA on Windows — backend + Flutter (reproducible procedure)

Owner/QA runs this; Claude makes all source changes through GitHub. Never paste passwords, `.env` contents, real phone numbers or NIC numbers into chat or screenshots.

## 0. One-time setup (already done on the owner's laptop)
PHP 8.4 (extensions per IW-003 runbook), Composer, PostgreSQL 17 with databases `ironworks_local` and `ironworks_test` owned by user `ironworks`, Flutter 3.50.2, Android emulator.
The owner's checkout is `E:\Projects\ironworks.lk`; PHP 8.4 is `E:\Software\php-8.4` (first in the System Path, 2026-12-14). Your `.env` driver choices (fake SMS etc.) do not affect `php artisan test` (IW-108).
Your PostgreSQL may stay on Sri Lanka time — since 2026-12-06 the app forces UTC on every connection.

## 1. Get one branch (always the top of the stack you want to test)
```powershell
cd C:\projects\ironworks.lk
git status                     # must say "nothing to commit"; untracked mobile\ leftovers are OK (see §6)
git fetch origin
git switch feature/IW-015-audit-log
git pull --ff-only             # only fast-forward: never rewrites your local work
git log -1 --oneline           # compare with the commit ID in Claude's report
```

## 2. Backend
```powershell
cd backend
composer install               # exact library versions from composer.lock
php artisan migrate            # your ironworks_local database: adds new tables only
php artisan test               # uses ironworks_test (phpunit.xml switches it automatically)
php artisan ironworks:preflight
php artisan ironworks:audit-verify
```
Expected: `Tests: N passed` with N as in the PR report, 0 failed; preflight "All preflight checks passed"; "Audit chain intact".
Do **not** set `APP_ENV`/`DB_*` environment variables in PowerShell before running tests; phpunit.xml does it. If you did: `Remove-Item Env:APP_ENV, Env:DB_DATABASE -ErrorAction SilentlyContinue`, or open a new terminal.

## 3. Run the API for the app
```powershell
php artisan serve --host=0.0.0.0 --port=8000
```
Keep this window open. Admin console: `http://admin.localhost:8000/login` (create a staff account first: `docs/runbooks/BREAK_GLASS.md` §1).

## 4. Flutter (second terminal)
```powershell
cd C:\projects\ironworks.lk\mobile
flutter pub get
flutter analyze                # expect "No issues found!"
flutter test                   # expect "All tests passed!"
flutter run                    # emulator; app talks to http://10.0.2.2:8000
```
Sign in with test numbers `0700000001` … `0700009999` only, code `123456` (local only).

## 5. What to report
Branch + `git log -1 --oneline`, the `Tests:` line, any FAILED names with the first error lines (screenshots without secrets).

## 6. Untracked `mobile\` folder after switching to an older backend-only branch
Branches before PR #9 have no Flutter code. Git removes the tracked app files but leaves files it never tracked there (`build\`, `.dart_tool\`, `android\local.properties`, IDE files), so `git status` shows `mobile/` as untracked. This is harmless: do not delete it. When you switch back to a branch with the app (#9 or later), Git restores the tracked files and the leftovers become ignored again. If Git ever says "untracked working tree files would be overwritten", stop and send that message — do not use `--force`.


## Demo content on your laptop (IW-112)

To see the app and website with sample sellers, products, machines, warehouses and jobs:

```
cd /d E:\Projects\ironworks.lk\backend
php artisan ironworks:demo-data
```

It prints the demo accounts (0700009001 … 0700009010). Sign in with one of them to see that seller's screens, or with
your own test number to browse as a customer. It works only when `APP_ENV=local`; on a server it refuses. Running it
again changes nothing. To start over: `php artisan migrate:fresh` (this deletes everything in your local database),
then `php artisan ironworks:demo-data`.


## Phone cannot connect ("connection failed")

1. Start the server for the phone, not only for the laptop: `php artisan serve --host=0.0.0.0 --port=8000`
   (plain `php artisan serve` listens only inside the laptop).
2. `ipconfig` → use the **IPv4 Address** of the Wi-Fi adapter, e.g. `http://192.168.1.20:8000/api/v1`.
3. Windows: Settings → Network → Wi-Fi → your network → **Private**. Then once, in a Command Prompt opened
   with *Run as administrator*:
   `netsh advfirewall firewall add rule name="IRONWORKS dev 8000" dir=in action=allow protocol=TCP localport=8000 profile=private`
4. On the phone's browser open `http://192.168.1.20:8000/api/v1/config` — you should see text starting with `{`.
5. In the app: Test server address → **Test connection** → Save → close the app fully → open again.
6. Remove the rule when you no longer need it: `netsh advfirewall firewall delete rule name="IRONWORKS dev 8000"`.
