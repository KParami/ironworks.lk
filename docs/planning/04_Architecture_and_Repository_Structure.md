# 04 — Architecture, Repository Structure and Architecture Decision Register

Status: **Proposal for owner approval (OD-02).** IDs: SUR-01…05, ARC-01…05, TECH3-01…03, DEV3-01, REL5-01, INT-01…06, CFG3-01, GEO-02, TR5-02.

## 1. Context — four surfaces, one backend

```mermaid
flowchart LR
  subgraph Clients
    A[Flutter app<br/>Android first, iOS later]
    W[Public website<br/>ironworks.lk — Laravel SSR]
    P[Provider portal<br/>portal.ironworks.lk]
    AD[Admin console<br/>admin.ironworks.lk]
  end
  subgraph Laravel["Laravel 13 modular monolith (one codebase)"]
    R1[api.ironworks.lk /api/v1<br/>token auth]
    R2[web routes<br/>session auth + CSRF]
    R3[admin routes<br/>staff guard + MFA]
    D[Domain modules<br/>services + policies]
    Q[Outbox + queue worker<br/>+ scheduler]
  end
  DB[(PostgreSQL)]
  FS[(Private file store<br/>outside web root)]
  EXT[[Adapters: SMS OTP · FCM push · email ·<br/>translation · maps · billing · malware scan]]
  A -->|HTTPS JSON| R1
  W --> R2
  P --> R2
  AD --> R3
  R1 --> D
  R2 --> D
  R3 --> D
  D --> DB
  D --> FS
  D --> Q
  Q --> EXT
```

**Key rule:** the API controllers, web controllers and admin controllers are thin. Every business rule, state change and permission check lives in the domain service + policy layer, so all four surfaces see the same authorized state (SUR-05 acceptance).

## 2. Backend module map (ARC-03 modular monolith)

| Module (namespace `App\Domain\…`) | Owns | Release |
|---|---|---|
| Identity | users, actors, organizations, memberships, roles, OTP, sessions, devices, staff accounts, MFA | R1 |
| Verification | verification cases, documents, scopes, expiry, appeals | R1 |
| Catalogue | categories, synonyms, form versions, attributes | R1 |
| Geo | provinces, districts, towns, private locations, distance | R1 |
| Providers | provider profiles, capabilities, service areas, availability, portfolio | R1 |
| Requests | jobs (service requests), direct RFQs, inspections, questions | R1 |
| Quotes | bids, bid versions, cost items, award, agreements | R1 |
| Projects | projects, milestones, progress, changes, completion, payment declarations | R1 |
| Messaging | activity registry, conversations, messages, receipts, blocks | R1 |
| Notifications | outbox, alert preferences, deliveries, devices, templates | R1 |
| Trust | reviews, reports, cases, disputes, penalties, appeals, provenance | R1 |
| Localization | locale resources, translation jobs, content translations, glossary | R1 |
| Config | config registry/versions, feature flags, home sections, themes, policies | R1 |
| Privacy | consent, privacy requests, retention holds, deletion | R1 |
| Revenue | plans, entitlements, credit ledger, campaigns, placements, ad events, invoices (sandbox) | R1 foundation |
| Property | properties, units, listing versions, inquiries, viewings → offers, leases (R2) | R1b / R2 |
| Rental, Labour, Materials | per V2 §07–09 | R2 |
| Employment | employment listings, applications, interviews, offers | R2 (legal-gated) |
| Payments | payment intents/events, gateway adapters | R3 |
| Audit & Ops | audit events, health, backup status | R1 |

Modules talk to each other through **service interfaces and domain events**, not by reaching into each other's tables.

## 3. Cross-cutting design rules

1. **Actor context** (INT-01): every authenticated API call carries `X-Actor-Id`; middleware checks the user belongs to that actor; policies check actor + role + resource + case context.
2. **Deny by default** (SEC-02): every route has a policy; a CI test fails if a route has none.
3. **Public projections**: public serializers are separate classes (`PublicJobResource`) that physically cannot read private columns (private location lives in its own table).
4. **Money**: `numeric(14,2)` in DB, decimal strings in JSON, `brick/math` in PHP. Never floats.
5. **Time**: `timestamptz` in UTC; display Asia/Colombo.
6. **IDs**: UUID v7 (time-ordered) primary keys.
7. **Idempotency** (API-07, TECH3-03): `Idempotency-Key` header stored with actor+operation+payload hash.
8. **Outbox** (GEO-02): state change + outbox row in the same DB transaction; worker publishes alerts/translations.
9. **Concurrency**: `SELECT … FOR UPDATE` + unique partial indexes (one active award per job); `EXCLUDE USING gist` for time-range non-overlap where the extension is available.
10. **Config is data, not code** (CFG3-01): typed registry; no HTML/script/SQL in config.
11. **Adapters** for every external service with a `Fake`/`Null` implementation used in local, CI and until the owner approves the vendor.
12. **Untrusted text**: user content and machine-translation output are escaped on render and never executed (TR5-04).

## 4. Repository structure (monorepo, private, company-owned)

```
ironworks.lk/
├─ CLAUDE.md                     # rules for AI-assisted work (existing; not overwritten)
├─ README.md                     # how to set up, run, test
├─ .gitignore  .editorconfig  .gitattributes
├─ .github/
│  ├─ workflows/ backend.yml mobile.yml api-contract.yml security.yml
│  ├─ CODEOWNERS  pull_request_template.md  ISSUE_TEMPLATE/
├─ docs/
│  ├─ IRONWORKS_Final_Developer_Launch_v5.md   IMPLEMENTATION_ADDENDUM.md
│  ├─ planning/        # this WP-00 package (01–11)
│  ├─ adr/             # ADR-001.md …
│  ├─ api/openapi/ironworks-api-v1.yaml   api/postman/
│  ├─ erd/  threat-model/  runbooks/  test-evidence/
├─ backend/                      # Laravel 13
│  ├─ app/Domain/<Module>/{Models,Services,Policies,Events,Http}/
│  ├─ app/Http/{Api/V1,Web,Portal,Admin}/   # thin controllers per surface
│  ├─ app/Infrastructure/Adapters/{Sms,Push,Translation,Maps,Storage,Billing,Scan}/
│  ├─ database/migrations  database/seeders  database/seed-data/(categories.csv, geo.csv)
│  ├─ resources/views/{public,portal,admin}/  lang/{en,si,ta}/
│  ├─ routes/{api.php,web.php,portal.php,admin.php}
│  └─ tests/{Unit,Feature,Contract,Security}/
├─ mobile/                       # Flutter
│  ├─ lib/{app,core,features/<feature>,l10n}/  lib/l10n/app_en.arb app_si.arb app_ta.arb
│  ├─ android/  ios/  test/  integration_test/
│  └─ .fvmrc                     # pinned Flutter version
├─ infra/                        # deployment templates, NO credentials
│  ├─ hosting/exclusive/ (deploy steps, cron, supervisor templates)
│  └─ env/.env.example (backend), dart-defines.example (mobile)
└─ tools/wp00/check-env.ps1
```

Branches: `main` (protected) ← `feature/IW-0xx-short-name`. One ticket per branch (DEV3-01).

## 5. Environments

| Env | Where | Data | Keys | Notes |
|---|---|---|---|---|
| local | your PC | synthetic seeds only | fake adapters | `.env` gitignored |
| CI | GitHub Actions | ephemeral PostgreSQL service | none / test-only | runs tests, scans |
| staging | Exclusive Hosting subdomain | synthetic only | sandbox SMS/billing | HTTP basic auth, noindex |
| production | Exclusive Hosting (conditional) or VPS after gates | real | live, owner-held | only after WP-09 gates + owner approval |

## 6. Architecture Decision Register (proposed — each becomes `docs/adr/ADR-0xx.md`)

| ADR | Decision | Status | Alternatives considered |
|---|---|---|---|
| ADR-001 | Laravel 13 modular monolith serving API, public web, portal and admin from one codebase | Proposed | Separate services (too heavy for solo); Node backend (not needed, V5 SUR-05) |
| ADR-002 | PostgreSQL single engine; `btree_gist`, `pgcrypto`, `pg_trgm` if host allows; PostGIS later | Proposed (preflight) | MySQL (weaker exclusion constraints) |
| ADR-003 | Flutter for mobile only; public site/portal server-rendered (SEO, low data) | Proposed | Flutter Web (poor SEO, heavy) |
| ADR-004 | Mobile auth: OTP → short-lived access token (15 min) + rotating refresh token with family reuse detection; tokens hashed in DB; flutter_secure_storage | Proposed | Laravel Sanctum plain tokens (no rotation) — Sanctum may be used underneath with custom rotation |
| ADR-005 | Admin UI: Blade + Livewire, own policy layer; Filament only after spike | Proposed | Filament now |
| ADR-006 | Database-backed queue + transactional outbox; Supervisor worker in prod; batch via scheduler in staging | Proposed | Redis queue (16 MB too small) |
| ADR-007 | `FileStore` interface; private disk outside web root for pilot; S3-compatible after approval; signed URLs ≤ 5 min | Proposed | Public bucket (forbidden) |
| ADR-008 | Location: private exact location table + coarse public area; distance via indexed bounding box + haversine; no background GPS | Proposed | PostGIS (not assumed available) |
| ADR-009 | API: REST JSON `/api/v1`, OpenAPI 3.1 written **before** code per slice; generated Dart client | Proposed | GraphQL |
| ADR-010 | Translation: async adapter, content-hash cache, null provider until approved, originals always kept | Proposed | Client-side translation (leaks keys/data) |
| ADR-011 | Notifications: FCM for Android (APNs via FCM later), generic payloads with opaque IDs, in-app centre authoritative | Proposed | SMS for alerts (cost) |
| ADR-012 | Search: PostgreSQL full-text + `pg_trgm` + reviewed alias dictionary for si/ta/transliteration | Proposed | External search service (cost) |
| ADR-013 | Billing: adapters with sandbox; live flag off; Play Billing for digital entitlements on Android | Proposed | — |
| ADR-014 | Polling (incremental, backoff) + push for chat; no WebSockets in R1 | Proposed | Pusher/Reverb (host/cost) |
