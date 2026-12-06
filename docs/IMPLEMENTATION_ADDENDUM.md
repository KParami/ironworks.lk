# IRONWORKS.LK — Implementation Addendum

This file records decisions and changes made **after** the V5 baseline. It takes precedence over `docs/IRONWORKS_Final_Developer_Launch_v5.md` (CLAUDE.md §2). Each entry has an ID (ADD-xx), a status and the requirements it changes. Nothing is deleted from the baseline; superseded parts are marked here.

Status values: **Adopted** (in force) · **Adopted – owner to confirm** (in force for planning; reversible until code depends on it) · **Proposed** · **Superseded**.

| ID | Date | Status | Decision / change | Affects |
|---|---|---|---|---|
| ADD-01 | 2026-12-06 | Adopted | **Precedence:** this addendum → V5 → V4 → V3 → V2. | V5 §01 |
| ADD-02 | 2026-12-06 | Adopted | **Delegation:** the owner stated the V5 document is a working draft and asked Claude to make the technical decisions, create everything needed, push it to Git and report every change. Business, legal, price, brand, launch-geography and spending decisions remain the owner's (docs/planning/02 §4). | REL5-04, DEC-01…05 |
| ADD-03 | 2026-12-06 | **Adopted – owner to confirm** | **Mobile delivery for R1 = installable Progressive Web App (PWA) built in the same Laravel codebase, published to Google Play as a Trusted Web Activity (TWA).** Flutter native app is deferred, not removed: the versioned `/api/v1` stays, so a native app can be added later if real users need it. Reasons: one codebase and one language for a solo owner; runs fully on the authorized PHP hosting; updates without store review; can be built and tested end-to-end in CI; Android-first goal is met through Play Store. Trade-offs accepted: Chrome required on Android for TWA; iOS gets web/PWA (home-screen install) until a native iOS app is justified; web push on iOS only after "Add to Home Screen". | SUR-02, TECH3-01, ARC-01, UX-01…08 (mobile parts), LOC-01 (ARB → Laravel lang files), WP-05, LA-03, IW-006, IW-060…066, mobile.yml |
| ADD-04 | 2026-12-06 | Adopted | **Hosting:** Exclusive Hosting Multi-Exclusive remains the only authorized hosting. PostgreSQL is the target engine; the hosting preflight (docs/planning/03) must pass before any feature depends on it. A VPS is used only after a failed gate **and** owner approval of the cost. | INF-01…06, ARC-01 |
| ADD-05 | 2026-12-06 | Adopted | **Navigation:** one consistent bottom bar (Home · Search · Post · Activity · Messages) for every mode; provider tools live in Home/Activity (resolves C-01). | UX-02, UX-03, UX5-02 |
| ADD-06 | 2026-12-06 | Adopted | **Files:** private disk outside the web root with 5-minute signed URLs; quarantine until scanned; S3-compatible storage only after approval (ADR-007). | ARC-04, SEC-05 |
| ADD-07 | 2026-12-06 | Adopted | **No third-party ad SDK in R1** (AdMob removed from R1); direct/managed sponsored placements only. | MOB-R04, FR-ADS-08 |
| ADD-08 | 2026-12-06 | Adopted – owner to confirm | **Pilot scope:** service requests, quotes, projects, provider directory, location alerts, public website, admin, trilingual UI; category families A–F enabled, G–K seeded but disabled; 2–3 pilot districts chosen by the owner. | REL5-02, CAT-01, OD-05 |
| ADD-09 | 2026-12-06 | Adopted | **Way of working for a solo owner:** Claude prepares each ticket on a branch with tests; GitHub CI re-runs them; the owner reviews and merges. Planning/config tickets IW-001…003 were merged directly to start `main` (empty repository). An independent reviewer is still required before public launch — not waivable. | DEV3-01, REL5-01, CFG3-04 |
| ADD-10 | 2026-12-06 | Adopted | **Dependency sourcing:** Claude's workspace cannot reach Packagist, so PHP dependencies are resolved from the packages' official GitHub repositories at released tags; `composer.lock` is committed; CI installs the same locked versions on GitHub. No vendored code is edited. | SAFE3-04, NFR-08 |
| ADD-11 | 2026-12-06 | Adopted | **Machine translation:** pipeline built with a null provider (shows original + "translation pending") until the owner approves a provider and processor terms (OD-07). | TR5-02, TR5-03 |
| ADD-12 | 2026-12-06 | Adopted | **Specification copy:** `docs/IRONWORKS_Final_Developer_Launch_v5.md` added as a text copy of the PDF for search and versioning. | REL5-01 |
| ADD-13 | 2026-12-06 | Adopted | **Admin and portal UI:** Laravel Blade + small vanilla JS/Alpine-style progressive enhancement; no SPA framework; Filament not used in R1 (ADR-005). | SUR-03, SUR-04, TECH3-01 |

## Consequences of ADD-03 (if confirmed)
- Ticket IW-006 becomes "PWA shell": web app manifest, service worker (offline page + draft cache), install prompt, Web Push (VAPID) adapter, Android TWA project (Bubblewrap) with Digital Asset Links.
- Tickets IW-060…066 become mobile-first Blade screens in the same codebase, sharing policies with the website and portal.
- `mobile.yml` CI and the Flutter parts of the IW-003 runbook are retired; the owner does not need Flutter or Android Studio until the TWA build step (only the Java JDK + Bubblewrap, documented when we get there).
- docs/planning 03, 04, 08, 09, 10 will be updated in the ticket that implements IW-006.
- If the owner prefers Flutter, ADD-03 is marked Superseded and the original plan applies.
