# 09 — Ordered Tickets, Release Phases and Acceptance Tests

Status: **Proposed backlog — nothing starts until you approve WP-00.** IDs: WP-00…10, DEV3-02/03/04, REL5-01…03, P3-04, BR-06, QA-01…08, LA-01…05, plus every module ID via the RTM (doc 01).

## 1. How every ticket runs (from V3 DEV3-03/04, V4 §04, V5 §09 — CLAUDE.md to be re-checked once readable)
1. Branch `feature/IW-0xx-name` from `main`. One ticket per branch.
2. Before editing, Claude lists: requirement IDs, assumptions, affected files, schema/API change, security implications, tests to add.
3. Contract first (OpenAPI), then migration, domain service + policy, controllers, UI, translations, audit, error states, docs.
4. Tests: positive, **negative authorization**, concurrency/idempotency, locale where relevant. Claude runs them and reports **actual** commands and results, changed files, migration/rollback, residual risks. Failed or skipped tests are listed explicitly.
5. Stop for your review. You inspect the diff, run it locally, push, wait for green CI, merge. No production deploy without your explicit approval.
6. **Definition of done:** acceptance evidence + security tests + three locales + error states + docs + migration/rollback + CI green + review. Otherwise not done.

## 2. Release phases and gates

| Phase | Scope | Exit gate (all must be true) |
|---|---|---|
| **R0** Foundation | IW-001…009 | WP-00 approved; repo + CI green; local setup reproducible; hosting preflight recorded (pass or migration decision); prototype approved |
| **R1** Core (closed pilot) | IW-010…072 | All R1 acceptance tests pass on staging; zero open critical/high security/integrity defects; si/ta core strings reviewed; usability 8/10 target attempted with real users (UX5-04); restore drill done; independent review of auth/privacy; legal texts approved |
| **R1b** Property listings | IW-080…081 | Property authority check, coarse location, moderation, viewing tests (T-WH) |
| **R2** Expansion | IW-090…094 | Per-module gates (lease, rental, labour, materials, employment legal review) |
| **R3** Payments / enterprise | IW-100…101 | Regulatory/merchant approval, finance reviewer, reconciliation |
| **Pre-public** | IW-110…114 | WP-09: load/restore, pentest, store readiness, staged rollout, monitoring, signed gates |
| **Ongoing** | IW-120 | WP-10 operations cadence |
| IW-121 | System status, failed jobs, storage, delivery status, backup age, incident register, global admin search, admin notifications | BOP-14 | IW-020 | No secrets displayed |

## 3. Ordered tickets

| # | Ticket | Requirement IDs | Depends on | Acceptance (summary) |
|---|---|---|---|---|
| IW-001 | WP-00 planning package (this) | WP-00, REL5-01, DEC-05, DEV3-02 | — | Owner approval recorded in doc 02 §5 |
| IW-002 | Repo bootstrap: folders, .gitignore, .editorconfig, CODEOWNERS, PR template, branch protection guide, gitleaks pre-commit | DEV3-01, TECH3-02, ARC-05, SAFE3-04 | IW-001 | Fresh clone has documented layout; secret scan blocks a planted fake key |
| IW-003 | Local setup guide + verified on your PC | WP-01, LA-01 | IW-002 | `check-env.ps1` all present; `flutter doctor` OK for Android |
| IW-004 | Hosting preflight (support ticket + P-1…P-13) | INF-01/02, LA-01, SUR-05 | OD-03 | Results table in doc 03 §5 filled; pass/fail decision |
| IW-005 | Laravel 13 skeleton: module folders, /health, actor-context middleware stub, error format, request ID, preflight tests (locking, decimals, UTC) | ARC-01/03, TECH3-01/03, API-06 | IW-002 | `php artisan test` green locally + CI; preflight tests pass on staging |
| IW-006 | Flutter skeleton: flavors dev/staging/prod, l10n ARB en/si/ta, theme tokens, fonts, routing, secure storage stub | SUR-02, LOC-01, UX-08 | IW-002 | `flutter analyze` + `flutter test` green; app runs on emulator in 3 languages |
| IW-007 | CI: backend tests, Larastan, Pint, composer audit, Flutter analyze/test, Spectral, gitleaks, OSV | OPS-01, SAFE3-04, NFR-08 | IW-005/006 | All jobs green on PR; failing test blocks merge |
| IW-008 | Staging deploy runbook (manual, owner-run) + noindex + basic auth | ARC-02, INF-03, LA-01 | IW-004/007 | Staging smoke test; `.env`/`.git` not reachable |
| IW-009 | Design system + clickable prototype (Figma) for R1 screens in 3 languages | UX-01…08, UX5-01/02, UI3-01, BRAND-* | IW-001 | Owner approves prototype |
| IW-010 | Users, actors, orgs, memberships, roles schema + policies | FR-ID-02/03/04, INT-01, ER-01/06, P3-01 | IW-005 | Last-owner rule; cross-actor access denied |
| IW-011 | OTP auth (fake + sandbox SMS adapter), E.164, throttles, anti-enumeration | FR-ID-01, SEC-01/06, SAFE3-01 | IW-010, OD-10 | AT-SEC-01, AT-ID-01 |
| IW-012 | Tokens & sessions: rotation, reuse detection, revoke, devices | SEC-01, FR-ID-07 | IW-011 | AT-SEC-02 |
| IW-013 | Role activation & actor switching; permissions endpoint | FR-ID-03/05, API-01 | IW-010 | AT-ID-03 |
| IW-014 | Staff guard, MFA, step-up, break-glass procedure | SUR-03, SEC-01, CFG3-05 | IW-010 | AT-SEC-03 |
| IW-015 | Audit events (append-only, hash chain), log redaction | SEC-07, TRUST5-04 | IW-005 | No OTP/NIC in logs test |
| IW-016 | Files: upload intents, quarantine, scan adapter, signed download, EXIF strip | SEC-05, ARC-04, TRUST5-04 | IW-005, OD-12 | AT-SEC-07/08 |
| IW-017 | Verification cases & private documents; case-bound viewer | FR-ID-05/06, TRUST5-01/04 | IW-014/016 | Provider A cannot see B's evidence |
| IW-017m | App: provider verification screens with document upload | FR-ID-05/06 | IW-017 | Upload → submit → status shown in 3 languages |
| IW-018 | Consent, policy acceptance, privacy requests, account deletion (app + web) | SAFE3-03, PRIV-01…04, MOB-C03/04 | IW-012 | Deletion keeps only documented holds |
| IW-020 | Admin shell + staff RBAC + maker-checker framework | FR-ADM-06, CFG3-04/05, ADM-UI03/04 | IW-014 | No self-approval; direct API denied |
| IW-021 | Typed config registry, versions, publish/rollback, `/config` ETag | CFG-01/05/06/07, CFG3-01, MOB-C01, ADM5-01 | IW-020 | AT-CFG-01…04 |
| IW-022 | Locale resources, UI translation workspace, glossary | LOC-01/02, TR5-01/05 | IW-021 | Missing critical key blocks publish |
| IW-023 | Geo taxonomy import (province/district/town) | GEO-01, BR-05 | IW-021, OD-08 | Labels in 3 locales; licence recorded |
| IW-024 | Category seed import (preview/validate/publish/rollback, idempotent) | CAT-01/06, CFG-02 | IW-022 | Re-import creates no duplicates |
| IW-025 | Dynamic form builder + server validator | CAT-02, CFG-02/03, CFG3-02, MOB-C06 | IW-024 | Old answers preserved after form change |
| IW-026 | Feature flags, module gating, maintenance, min app version | CFG-05/06, MOB-C05 | IW-021 | Disabled module keeps obligations |
| IW-027 | Home builder sections + theme versions | CFG-04, BRAND-01…05 | IW-021 | Low-contrast theme rejected |
| IW-028 | Legal policy CMS + acceptance capture | LEG-07, MOB-C03 | IW-022 | Version + locale recorded per acceptance |
| IW-029 | Content CMS: pages, blog/news, banners, onboarding, contact, SEO, website/app placements, preview, versions, rollback (doc 14) | BOP-04, FR-ADM-05 | IW-021/022 | Draft never public; rollback restores |
| IW-030 | Provider profiles, services, areas, availability, pricing, portfolio | FR-DIS-04…07, CAT-03 | IW-013/024 | Hourly ≠ fixed comparison |
| IW-031 | Directory search + public projection + synonyms | FR-DIS-01…03/08, UX5-03, CAT-03 | IW-030 | Suspended excluded; no private fields in guest API |
| IW-032 | Service requests lifecycle + private location + moderation hold | FR-JOB-01…03/07, CAT-02, WORK5-01 | IW-025 | AT-JOB-01…03 |
| IW-033 | Direct RFQ | FR-JOB-06 | IW-032 | RFQ through accepted quote |
| IW-034 | Outbox, worker, scheduler; location alert matcher; deliveries; quiet hours; dedup | GEO-02/03, CAT-05, WORK5-03, ARC-03 | IW-032, OD-09 | AT-GEO-01…08 |
| IW-035 | Devices + FCM adapter + notification centre | FR-COM-05/06/07, GEO-03 | IW-034 | Push payload has no address/NIC |
| IW-036 | Questions & inspections | FR-JOB-05 | IW-032 | Reschedule inspection |
| IW-037 | Quote builder, bid versions, compare | FR-BID-01…03, CAT-04 | IW-032 | Server totals; superseded version not acceptable |
| IW-038 | Atomic award + agreement snapshot | FR-BID-04, INT-02 | IW-037 | Concurrent award = one winner |
| IW-039 | Projects: milestones, progress, changes, completion, payment declarations | FR-PRJ-01…04 | IW-038 | Correction keeps history |
| IW-040 | Messaging (activity registry, polling, attachments, block/report) | FR-COM-01…04, ARC-04 | IW-016/032 | Outsider cannot read thread |
| IW-041 | Reviews | FR-TRU-01/02 | IW-039 | Needs genuine completed activity |
| IW-042 | Reports, cases, disputes, penalties, appeals, safety | FR-TRU-03…08, TRUST5-05 | IW-020/040 | Appeal ≠ original officer |
| IW-043 | Support tickets (expanded, doc 14): reference numbers, categories, priority, assignment/escalation, internal notes, conversation (near-real-time), attachments, SLA with business hours, CSAT, reopen, suggestion/bug types; app + web + admin | FR-COM-08, BOP-03 | IW-016/020 | Case-bound staff access logged; internal notes never in API |
| IW-044 | Listing translation pipeline (null provider; admin queue) | TR5-02…05 | IW-022/034 | AT-TR-01…06 |
| IW-045 | Provenance, attestation, reconfirmation & expiry | TRUST5-01/02 | IW-031 | Stale listing expires with notice |
| IW-046 | Saved searches & favourites | FR-DIS-08, GEO-03 | IW-031 | Alerts respect consent |
| IW-047 | Help centre: FAQ + knowledge base (en/si/ta), search, linked from ticket form | BOP-03 | IW-029 | Unpublished article invisible |
| IW-050 | Public website SSR + SEO rules + policy pages + deletion page | SUR-01 | IW-031/028 | Exact location absent from HTML/sitemap |
| IW-051 | Provider portal core | SUR-04 | IW-037 | Same authorized state as mobile |
| IW-052 | Customer web activities | SUR-04 | IW-032 | — |
| IW-055 | Admin moderation, verification, user mgmt (masked) | FR-ADM-02/03/04, ADM-UI05 | IW-020 | Masked by default; reasons required |
| IW-056 | Admin dashboard & reports | FR-ADM-01/08, ADM5-03, CAT-06 | IW-055 | Small cohorts suppressed |
| IW-057 | Admin 360° account/business view, staff-side session revoke, suspension + appeal entry | BOP-09, FR-ADM-02 | IW-055 | Masked by default; every open logged |
| IW-058 | Custom staff roles; Operations, Advertising, Marketing, Auditor roles; staff onboarding/offboarding; activity history | BOP-10 | IW-020 | Separation-of-duty pairs cannot be combined |
| IW-060 | Flutter core: generated API client, auth, language, config cache, secure storage | SUR-02, SEC-08, MOB-C01 | IW-006/012/021 | Tokens only in secure storage |
| IW-061a | Customer/Provider mode switcher, provider home shell, `/me` available_modes (ADR-017) | SUR-02, FR-ID-03, P3-02, UX5-02 | IW-013/021 | Switch without re-login; forced provider mode refused by API; en/si/ta |
| IW-061 | Home, search, map/list, guest discovery, deep links | UX5-01/03, FR-DIS-*, P3-02 | IW-060/031 | Works without GPS |
| IW-062 | Post flows: dynamic forms, offline drafts, uploads | UX5-02, UX-05, MOB-C06 | IW-060/025 | Draft survives network loss |
| IW-063 | Provider flows: matching, quote builder, bids, projects | UX-03/04 | IW-060/037 | End-to-end UAT |
| IW-064 | Activity, messages, notification centre, push | FR-COM-*, UX5-02 | IW-060/035/040 | Deep link rechecks access |
| IW-065 | Profile, roles, members, sessions, privacy/delete | FR-ID-07, MOB-C04 | IW-060/018 | Delete flow reachable in app |
| IW-066 | Accessibility, low-end Android performance, offline/error states | UX5-04, NFR-03/06/07 | IW-061…065 | Device matrix report |
| IW-070 | Plans, entitlements, credit ledger (no live billing) | REV-C01…07, FR-REV-*, REV3-01 | IW-020 | Quota race safe; flag off |
| IW-071 | Ads: placements, advertiser CRM, campaigns, sponsored labels, event dedup; live only after approval + verified payment or approved free campaign (doc 14) | FR-ADS-*, REV3-02…04, ADM5-02, BOP-05 | IW-070/074 | Expired or unpaid campaign invisible |
| IW-072 | Billing adapters sandbox + signed webhooks | FR-PAY-01…07, REV3-05, MOB-R02 | IW-070 | Duplicate webhook harmless |
| IW-073 | Platform ledger: income/expense categories, append-only entries, reversals, expenses, reports, CSV/Excel/PDF, approval thresholds | BOP-07, REV-C06 | IW-020 | DB refuses edits; reversal nets to zero |
| IW-074 | Billing: profiles, invoice series, invoices, PDF, email/in-app, receipts, credit notes, bank-transfer slip verification (maker-checker) | BOP-08, FR-PAY-05/06 | IW-073/016; OD-01 for production | Gap-free numbers under concurrency; no double verification |
| IW-075 | Discount codes, promotional prices, free trials | BOP-06 | IW-070 | Expired code refused |
| IW-076 | Marketing campaigns: segments, multilingual templates, schedules, budgets, rate limits, delivery monitoring, email adapter | BOP-11 | IW-035/018 | No send without consent |
| IW-077 | Metric dictionary + analytics dashboards | BOP-13 | IW-056 | Small cohorts suppressed; definitions shown |
| IW-080 | Property provider role + authority verification | WH-01, WH-07 | IW-017 | No public deed/NIC |
| IW-081 | Property listings, search, inquiries, viewings | WH-02…05, WH-08 | IW-080 | T-WH listing tests |
| IW-090 | Lease offers, leases, handover (R2) | WH-06…08 | IW-081 + counsel | Two concurrent acceptances → one winner |
| IW-091 | Equipment rental (R2) | FR-REN-01…08, DATA-03 | gate | No overlapping unit reservations |
| IW-092 | Labour supply (R2) | FR-LAB-01…08, DATA-04 | gate | Worker overlap prevented |
| IW-093 | Materials (R2) | FR-MAT-01…08, DATA-05 | gate | No overselling |
| IW-094 | Employment (R2, legal-gated) | WORK5-01…04 | OD-14 | Employer cannot see other employer's candidates |
| IW-100 | Approved physical payments/commissions (R3) | FR-PAY-08, FR-REV-07, REV-C05 | approvals | Reconciliation balances |
| IW-101 | Enterprise tools (R3) | BR-06 | — | — |
| IW-110 | Load test + restore drill | INF-04/05, NFR-*, T-INF | staging | Report signed |
| IW-111 | Independent security review + pentest | LA-02, SAFE3-04, SEC-* | R1 complete | Zero open critical/high |
| IW-112 | Store readiness: listing, data safety, closed test, signing | LA-03, PRIV-08 | OD-01/13 | Closed test running |
| IW-113 | Usability testing with tradespeople/customers | UX5-04 | IW-066 | Results + fixes recorded |
| IW-114 | Pilot launch runbook + go/no-go | LA-04, REL5-02/03 | all R1 gates | Signed go/no-go |
| IW-120 | Operations cadence (patches, backups, access reviews) | LA-05, WP-10, OPS-04 | pilot | Monthly checklist kept |
| IW-130 | Laravel 14 upgrade (when released and host supports it) | TECH3-01 | — | CI green after upgrade |

## 4. Acceptance test catalogue (groups referenced from the RTM)

| Group | Examples (each becomes automated tests and/or recorded UAT evidence) |
|---|---|
| AT-SUR | Job created in app → public projection on web → quote in portal → admin case view → award in app; same authorized state; direct-URL access to other account fails; cache invalidation; expired listing removed |
| AT-UX | Guest browse without account; account required only at contact/post/apply; language before sign-up; no GPS needed; 8/10 unassisted task target recorded |
| AT-TR | `15 x 20 ft` and `LKR 150,000` unchanged in si/ta; source edit invalidates translation; provider outage shows original; restricted file never sent; malicious text inert; glossary rollback |
| AT-TRUST | Unverified account cannot show restricted badge; suspended listing hidden but obligations survive; A cannot see B's evidence; paid advertiser cannot skip moderation; exact location absent from guest API/SEO/push/analytics; correction history; deletion leaves only lawful holds |
| AT-WORK | Roofing request receives quotes; worker finds nearby job without GPS; applicant chooses CV fields; employer isolation; expired job stops alerts; payment ≠ verification |
| AT-ID | Duplicate mobile, OTP replay/expiry, role switch, revoked membership, cross-business access, verification rejection |
| AT-SEC | OTP brute force, refresh reuse, admin MFA, mass assignment, SMS abuse caps, signed URL expiry, malicious upload |
| AT-AUTHZ | For every endpoint: other actor, wrong actor header, revoked session, suspended actor, staff without case |
| AT-DIS / AT-JOB / AT-BID / AT-PRJ | Search exclusions & sponsored transparency; publish/edit/cancel/match/reject ineligible bid; revision immutability; concurrent award one winner; completion correction & dispute |
| AT-GEO | 25 km boundary, location denied → district fallback, blocked/suspended excluded, duplicate event, expired job, quiet hours, opt-out, invalid token, queue outage, unauthorized deep link, trilingual text |
| AT-CAT | Re-import idempotent; disable category keeps agreements; form version change preserves answers; hourly vs fixed not equated |
| AT-CFG | Unauthorized publish, maker-checker, invalid form, stale version, unsupported widget skipped, rollback, flag keeps obligations, offline theme fallback |
| AT-COM / AT-TRU | Outsider cannot read chat; offline send retried once; marketing opt-out; review needs genuine activity; appeal reviewer independence; evidence survives deletion under hold |
| AT-WH | Unauthorized document denied; approximate location not reversible; stale expiry; concurrent lease acceptances one winner; viewing cancel releases slot; property search in 3 languages |
| AT-REV | Quota race, price version, store SKU mismatch, duplicate/forged webhook, refund/reversal, exclusive inventory, invalid clicks, reconciliation, billing disabled hides purchase |
| AT-REN / AT-LAB / AT-MAT | Overlap/stock concurrency, late return, damage dispute, partial fill, overtime, replacement, partial delivery, returns |
| AT-ADM | Every staff role/action, masked export, revocation, audit coverage |
| AT-PRIV | Policy version capture, optional consent withdrawal, access/deletion requests, retention holds |
| AT-NFR / AT-INF | Pilot load (50 concurrent, p95 read < 800 ms, write < 1.5 s), restore drill RPO/RTO, accessibility, low connectivity, compatibility, exposure checks |
| AT-API | OpenAPI lint, contract tests, idempotency (same payload → same result; changed → 409), standard errors |
| AT-REL / AT-GOV | Signed builds, store checklist, deletion URL, staged rollout, rollback, sign-offs present |

QA tracker fields (QA-08): requirement ID, test ID, preconditions, input, expected, actual, pass/fail, evidence link, environment, defect, tester, date, approver.
