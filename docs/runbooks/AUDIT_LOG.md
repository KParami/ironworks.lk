# Runbook: audit trail and security alerts (IW-015, ADR-016)

## What is recorded
Staff sign-in success/failure/lock/logout, MFA enrolment, recovery-code use and regeneration, step-up, staff created/suspended/unlocked/MFA re-issued; app sign-in and session revoke (logout, token theft); business created; member invited/accepted/role changed/revoked/left; marketplace role activated. Later tickets add verification, moderation, finance, exports and data-viewer reads.

## Daily check
```
php artisan ironworks:audit-verify
```
- "Audit chain intact (N events checked)" → fine.
- "Audit chain BROKEN at event #X" → **stop**: do not change the database; keep a copy of the database backup from before that time; tell the owner and the independent reviewer; compare with the last good backup. A security alert is sent automatically.
- On the live host the scheduler runs it every day at 02:15 Sri Lanka time (needs the cron line `* * * * * php /path/to/backend/artisan schedule:run` — added with the hosting setup).
- Copy the last line of the daily check (latest hash) into the backup report, so a full rewrite of history can also be noticed.

## Alerts
Set `IRONWORKS_SECURITY_ALERT_EMAIL` in the server `.env` (owner's email) once outgoing mail works on the host. Without it alerts are critical log lines only.

## Never
- Never roll back the `create_audit_events_table` migration in production — it deletes the evidence.
- Never disable the triggers. Never edit audit rows. Corrections are new events.
- Audit events have no retention deletion yet; retention rules come with OD-17 / IW-018.
