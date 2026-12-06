# 10 — CI, Staging, Backup/Rollback, Google Play Testing and Launch Plan

Status: **Plan — nothing deployed, nothing purchased.** IDs: OPS-01…04, LA-01…05, REL5-02/03, SAFE3-04, INF-03/05/06, NFR-04/05, PRIV-08, LA-03, MOB-C05, CFG-05.

## 1. Continuous integration (GitHub Actions, private repo) — IW-007
| Workflow | Trigger | Jobs | Blocks merge when |
|---|---|---|---|
| `backend.yml` | PR touching `backend/**` | PHP 8.4 + PostgreSQL 17 service → `composer install --no-scripts` (reviewed) → `php artisan migrate` (fresh) → Pest tests (Unit, Feature, Contract, Security) → Larastan → Pint check | any failure |
| `mobile.yml` | PR touching `mobile/**` | pinned Flutter → `flutter pub get` → `flutter analyze` → `flutter test` → ARB completeness check → debug APK build | any failure |
| `api-contract.yml` | PR touching `docs/api/**` or routes | Spectral lint; oasdiff breaking-change check vs `main` | errors / unapproved breaking change |
| `security.yml` | every PR + weekly | gitleaks (secrets), `composer audit`, OSV-Scanner for pub/composer, Dependabot alerts | secrets found or critical vuln |

**Branch protection on `main`:** PR required, all checks required, no force-push, no deletion, linear history, CODEOWNERS review. Solo period: you review every diff and record a self-review note; auth/finance/privacy/release PRs additionally need the independent reviewer (REL5-01).

**How you verify (once IW-007 is done):** GitHub → repo → *Actions* tab shows green ticks on the PR; *Settings → Branches* shows the protection rule on `main`.

## 2. Staging (IW-008)
- `staging.ironworks.lk` + `api-staging.ironworks.lk`: separate PostgreSQL DB, separate `.env`, separate storage folder, sandbox SMS/billing keys, HTTP basic auth, `X-Robots-Tag: noindex`.
- Synthetic data only (seeders). **No production personal data in staging, ever.**
- Deploys are **manual by you** from a tagged release (`v0.x.y-staging`), following the runbook: put maintenance → upload release folder → `composer install --no-dev` → `php artisan migrate --force` → `php artisan config:cache route:cache view:cache` → switch symlink → smoke test → leave maintenance. Claude prepares the steps; you run them.
- Smoke test checklist: `/api/v1/health` = ok; login with test number; create/publish draft job; queue job processed; signed file URL expires; `/.env` and `/.git/config` return 403/404.

## 3. Production environments and release (only after gates + your approval)
- Same runbook as staging with a **release folder per version + `current` symlink** so rollback = point symlink back.
- Database migrations must be **backward compatible** (expand → migrate → contract over two releases); no destructive migration without a verified backup and written recovery plan.
- Feature flags (CFG-05) turn modules/features off without a new app build; kill switch audited.

## 4. Backup, restore and rollback
| Item | Pilot (INF-05) | Scaled (NFR-04) |
|---|---|---|
| Database | Nightly `pg_dump -Fc`, encrypted (age/gpg), copied off-site; host daily backups as second layer | PITR (WAL archiving) — likely needs VPS/managed DB |
| Files | Nightly encrypted sync of private store with checksums | Versioned object storage |
| RPO / RTO target | 24 h / 8 h | 15 min / 4 h |
| Restore drill | Before pilot, then quarterly: restore into a scratch DB, compare row counts/checksums, time it, record evidence | Same + failover test |
| Alerting | Backup job writes heartbeat; missing heartbeat → email alert | Monitoring system |

Rollback options: (1) app code → previous release symlink; (2) config → rollback version in admin (creates a new version); (3) data → restore from backup (last resort, after impact assessment); (4) mobile → server feature flag + minimum version + corrective build (binaries cannot be instantly downgraded, LA-03).

## 5. Google Play testing path (Android first)

> Rules checked 2026-12-06; **re-verify on the Play Console Help Centre at submission** (LA-03).

1. **Account (OD-13):** create the Play Console developer account in the **legal operator's name (organization)**. A *personal* account created after 13 Nov 2023 must run a closed test with **at least 12 testers opted in for the last 14 continuous days** before it can apply for production. Organization accounts need a D-U-N-S number and business verification, which can take weeks — start early.
2. **App signing:** Play App Signing enabled; upload key generated on your PC, stored in a password manager + offline backup; never in Git or AI tools. Unique package name, e.g. `lk.ironworks.app` (owner to confirm).
3. **Tracks:**
   - *Internal testing* (you + a few staff): fastest feedback; does **not** count toward the 12-tester rule.
   - *Closed testing* (pilot users — real tradespeople and customers from pilot districts, ≥12, using Google accounts on an email list/Google Group). Keep them opted in ≥14 days if the personal-account rule applies. This also serves UX5-04 usability goals.
   - *Production* with **staged rollout** (e.g. 5 % → 20 % → 50 % → 100 %) after go/no-go.
4. **Store readiness checklist:** app name & icon (approved brand), screenshots and listing in English (+ Sinhala/Tamil where available), short/full description without unverifiable claims, category, content rating questionnaire, target audience (18+ proposed), **privacy policy URL**, **account deletion URL** (web route W-015) and in-app deletion, **Data safety form** matching actual data flows (phone, approximate/precise location optional, photos/files, messages, device IDs for push), permissions rationale (location optional, camera/photos, notifications), UGC policy: report/block/moderation in app, reviewer test account with test OTP number and review notes, target API level meeting Play's current requirement, billing: no digital purchases until Play Billing is integrated and approved.
5. **Rejection handling:** record reason → fix → retest → resubmit; keep API compatible with the previous supported build.

iOS (later): needs macOS/Xcode or an approved cloud build service, Apple Developer Program (organization), TestFlight, App Privacy details, Sign in / deletion rules — tracked in doc 11; not part of Android-first pilot.

## 6. Launch plan (pilot first — LA-04, REL5-02/03)
| Step | What | Who | Evidence |
|---|---|---|---|
| L-1 | R1 gates met on staging; independent review of auth/privacy | Claude + reviewer | test reports |
| L-2 | Legal texts approved in 3 languages; operator identity on site | Counsel/owner | signed texts |
| L-3 | Production environment preflight + restore drill | Owner | doc 03 §5 |
| L-4 | Genuine provider onboarding in pilot districts (with permission, real verification; **no fake listings or reviews**) | Owner/support | verification records |
| L-5 | Closed test (≥14 days) with real users; usability observation | Owner | test notes, fixes |
| L-6 | Go/no-go meeting: zero open critical/high security/integrity defects, monitoring on, support rota in 3 languages, backup operator named | Owner + reviewer | signed checklist |
| L-7 | Production staged rollout; daily monitoring (errors, queue age, OTP failures, spend) | Owner | dashboard |
| L-8 | Weekly review of metrics (matching latency, quote response, job-to-award, complaints, crash-free sessions) — expand districts only with sign-off | Owner | weekly report |
| L-9 | Paid features only after merchant/store sandbox→live review, tax/invoice, refund process, finance reviewer | Owner + finance | approvals |

## 7. Operations cadence (LA-05, OPS-04)
Daily: health/queue/error check, backup heartbeat, urgent fraud/safety queue. Weekly: dependency/security alerts, support trends. Monthly: access review, costs vs budget, metrics. Quarterly: restore drill, permission drill. After major change: security reassessment. Incident runbook: isolate → revoke keys/tokens → preserve evidence → assess data → restore → notify per legal advice → communicate → root cause.
