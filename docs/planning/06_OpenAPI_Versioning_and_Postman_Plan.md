# 06 — Versioned OpenAPI and Postman Plan

Status: **Draft contract.** IDs: API-01…08, INT-05, TECH3-03, TECH3-04, WORK5-04, TR5-05, SUR-05, ADR-009.
Draft file: `docs/api/openapi/ironworks-api-v1.yaml` (OpenAPI 3.1, 23 planned paths for the first R1 slices). It parses as YAML and every `$ref` resolves (checked 2026-12-06). It has **not** been linted with Spectral yet — that runs in CI from IW-007.

## 1. Rules (apply to every slice)
1. **Contract first.** For each ticket, the OpenAPI change is written and reviewed *before* the controller code (TECH3-03). CI fails if routes exist that are not in the spec (route-to-spec contract test).
2. **One API, one prefix:** `https://api.ironworks.lk/api/v1`. Admin routes under `/api/v1/admin/...` use a separate guard and staff scopes; no generic "update any field" endpoint.
3. **Versioning:** additive changes stay in v1 (new optional fields, new endpoints). Breaking changes → `/api/v2` with at least one supported mobile release overlap; `Deprecation` and `Sunset` headers on v1 endpoints scheduled for removal. Minimum supported app version is published in `/config` (MOB-C05).
4. **Standard headers:** `Authorization: Bearer`, `X-Actor-Id` (active actor), `Idempotency-Key` (create/award/booking/payment/reserve), `Accept-Language` (en/si/ta), `X-Request-Id` (echoed back).
5. **Errors:** `{error:{code,message,request_id,fields}}`; codes are stable machine strings (`auth.otp_expired`, `job.not_publishable`, `award.already_awarded`), messages localized. Status codes 401/403/404/409/422/429; never stack traces.
6. **Pagination:** cursor (`cursor`, `limit ≤ 50`, `next_cursor`).
7. **Money/time:** decimal strings + `LKR`; UTC ISO timestamps.
8. **Privacy:** public schemas (`*Public`) never contain phone, NIC, exact coordinates or document links. Each schema carries `x-data-class: public|internal|restricted` (added in IW-005 lint rule).
9. **Translations:** text fields that may be machine-translated return `{text, locale, machine_translated, revision}` alongside the original (TR5-05).
10. Route ordering: static routes (e.g. `/properties/search`) registered before `{id}` routes, and IDs constrained to UUID (TECH3-04).

## 2. Endpoint inventory by release (planned)

| Domain | Endpoints (prefix `/api/v1`) | Release | Ticket |
|---|---|---|---|
| System | GET /health | R0 | IW-005 |
| Auth | POST /auth/otp/request, /auth/otp/verify, /auth/refresh, /auth/logout | R1 | IW-011/012 |
| Me / actors | GET /me; GET/PATCH /me/settings; GET /me/sessions; DELETE /me/sessions/{id}; POST /actors; POST /actors/{id}/roles; GET /actors/{id}/permissions; organizations/{id}/members (invite/accept/revoke) | R1 | IW-010/013 |
| Verification | POST /verification-cases; POST /verification-cases/{id}/documents; POST /verification-cases/{id}/submit | R1 | IW-017 |
| Files | POST /files/upload-intents; PUT (signed upload); GET /files/{id}/download-url | R1 | IW-016 |
| Config & i18n | GET /config; GET /translations/{locale}; GET /policies/{type}; POST /consents | R1 | IW-021/022/028 |
| Catalogue & geo | GET /categories; GET /categories/{code}/form; GET /geo/districts; GET /search/suggest | R1 | IW-023/024/025 |
| Providers | GET /providers; GET /providers/{id}; GET/PATCH /me/provider-profile; services, areas, availability, portfolio | R1 | IW-030/031 |
| Jobs / RFQ | GET/POST /jobs; GET/PATCH /jobs/{id}; POST /jobs/{id}/publish|pause|extend|cancel; POST /direct-rfqs; POST /jobs/{id}/questions; POST /jobs/{id}/inspections | R1 | IW-032/033/036 |
| Bids / award | POST /jobs/{id}/bids; POST /bids/{id}/versions; POST /bids/{id}/withdraw|shortlist; POST /jobs/{id}/award; POST /awards/{id}/confirm|decline | R1 | IW-037/038 |
| Projects | GET /projects/{id}; POST /projects/{id}/progress|changes|completion|payment-declarations | R1 | IW-039 |
| Messaging | GET/POST /conversations; GET/POST /conversations/{id}/messages?since=; POST /messages/{id}/read; POST /blocks; POST /reports | R1 | IW-040 |
| Notifications | POST/DELETE /devices; GET /notifications; POST /notifications/{id}/read; GET/PATCH /me/alert-preferences; GET/POST /saved-searches | R1 | IW-034/035/046 |
| Trust | POST /reviews; POST /reviews/{id}/response; POST /cases; GET /cases/{id}; POST /cases/{id}/appeal; POST /support-tickets | R1 | IW-041/042/043 |
| Privacy | POST /privacy-requests (access/correction/deletion/export); GET /privacy-requests/{id} | R1 | IW-018 |
| Translation | GET /content/{revision}/translations; POST /translations/{id}/report | R1 | IW-044 |
| Revenue (sandbox) | GET /plans; GET /entitlements; GET /credits; POST /promotions; GET /campaigns; POST /payment-intents; POST /webhooks/{provider} (signed) | R1 foundation | IW-070/071/072 |
| Property | GET/POST /properties; GET/PATCH /properties/{id}; POST /properties/{id}/submit; GET /properties/search; POST /properties/{id}/inquiries; POST /property-inquiries/{id}/viewings; POST /viewings/{id}/confirm|cancel | R1b | IW-080/081 |
| Lease | POST /property-inquiries/{id}/offers; POST /property-offers/{id}/accept; POST /leases/{id}/confirm|handover|renew|end | R2 | IW-090 |
| Rental / labour / materials | /tools, /rental-requests, /rentals/{id}/handover; /labour-requests, /offers, /assignments/{id}/attendance; /products, /rfqs, /orders, /deliveries | R2 | IW-091/092/093 |
| Employment | /employment-listings, /applications, /interviews, /offers, /match-preferences | R2 | IW-094 |
| Admin | /admin/... per module (verification, moderation, config-versions/{id}/publish|rollback, categories/import, translations, campaigns, advertisers, ad-proposals, properties/moderation, cases, reports, audit) | R1+ | IW-020…056 |

## 3. Tooling and CI
| Step | Tool | Command (CI) | Pass when |
|---|---|---|---|
| Lint | Spectral (OpenAPI ruleset + our rules) | `npx @stoplight/spectral-cli lint docs/api/openapi/ironworks-api-v1.yaml` | 0 errors |
| Breaking-change check | oasdiff | `oasdiff breaking base.yaml head.yaml` | No breaking change in v1 without ADR |
| Contract tests | Laravel feature tests validate responses against schema | `php artisan test --testsuite=Contract` | All pass |
| Mobile client | `openapi-generator` (dart-dio) generates `mobile/packages/api_client` | in IW-060 | Generated code compiles; not hand-edited |
| Docs | Redocly static HTML published only to staging (noindex) | | |

## 4. Postman plan
- **Workspace:** private, owned by the company account (not personal). Collections generated from the OpenAPI file, never hand-maintained separately.
- **Collections:** `IRONWORKS v1 – Public`, `– Customer`, `– Provider`, `– Admin`, `– Security negatives` (IDOR attempts, expired tokens, replayed refresh tokens, wrong actor header, oversized uploads).
- **Environments:** `local`, `staging`. Variables: `baseUrl`, `actorId`, `accessToken` (set by test scripts at runtime). **No production environment in Postman; no real phone numbers; secrets only in Postman "vault"/current values, never in exported files committed to Git.**
- **Test data:** synthetic users from seeders (e.g. `+94700000001` test numbers that only work with the fake SMS adapter in local/staging).
- **Flow tests (Postman runner / Newman in CI later):** OTP login → create actor → activate provider role → create job → publish → provider sees matching job → bid → award → project created. Plus the negative suite.
- **Export:** `docs/api/postman/*.json` committed only after scrubbing tokens (CI secret scan blocks leaks).

### How you verify (owner)
1. Open Postman → Import → select `docs/api/openapi/ironworks-api-v1.yaml` → it creates a collection with all planned endpoints. *Expected:* folders per tag (Auth, Jobs, …).
2. Until IW-005 is built, requests will fail (no server). That is expected — this step only proves the contract is readable.
