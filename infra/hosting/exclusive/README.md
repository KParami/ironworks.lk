# Exclusive Hosting (Multi-Exclusive) — deployment templates

Templates only. **No credentials here.** Use only after the hosting preflight (docs/planning/03) passes and the owner approves the deploy.

## Folder layout on the host (example — adjust to the real home path)
```
~/apps/ironworks/
├─ releases/2026-12-10_1530_v0.1.0/   # one folder per release (backend/ contents)
├─ shared/.env                        # per environment, chmod 600, never in Git
├─ shared/storage/                    # Laravel storage (private files outside web root)
└─ current -> releases/<latest>       # symlink; rollback = point it back
```
Each subdomain's document root → `~/apps/ironworks/current/public` (staging uses its own tree `~/apps/ironworks-staging/...`).

## Cron (every minute; confirm the host allows 1-minute cron — OD-09)
```
* * * * * cd ~/apps/ironworks/current && php artisan schedule:run >> /dev/null 2>&1
```

## Supervisor (production only — the plan allows one process)
```
[program:ironworks-queue]
command=php /home/USER/apps/ironworks/current/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/home/USER/apps/ironworks/shared/storage/logs/queue.log
```
Staging (no second Supervisor slot) runs queued jobs from the scheduler with `queue:work --stop-when-empty` (ADR-006).

## Scripts (IW-008)
The ready-made scripts are in `tools/deploy/` (build on Windows: `build-release.ps1`; on the server: `setup.sh`, `deploy.sh`, `backup.sh`, `rollback.sh`). Step-by-step guide: `docs/runbooks/DEPLOY_EXCLUSIVE_HOSTING.md`. The manual steps below are what `deploy.sh` does.

## Deploy steps (owner runs them; Claude prepares)
1. `php artisan down --secret=<random>` 
2. Upload the tagged release folder; link `shared/.env` and `shared/storage`
3. `composer install --no-dev --optimize-autoloader --no-interaction`
4. `php artisan migrate --force` (only backward-compatible migrations; backup taken first)
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
6. Switch `current` symlink; `php artisan queue:restart`
7. `php artisan up`; run the smoke test list in docs/planning/10 §2
Rollback: point `current` to the previous release, `php artisan queue:restart`; data restore only via the restore runbook.
