# 07 — RBAC Permission Matrix and Threat Model

Status: **Draft for owner + independent reviewer.** IDs: SEC-01…08, SAFE3-01…04, CFG3-04/05, FR-ADM-06, ADM-UI04/05, FR-ID-03/04/08, P3-01, TRUST5-03/04, INT-01, ER-06, SUR-03/04, LA-02.

## 1. Authorization model

Every request is decided by **four checks**, all server-side (never by hidden buttons):
1. **Authenticated principal** — app/web user (user guard) or staff (staff guard, MFA). The two are never mixed (SUR-03/04: provider portal never reuses staff privileges).
2. **Actor context** — `X-Actor-Id` (API) / selected business (web); user must hold an active membership.
3. **Role + organization permission** — actor role active (and verified where required); org member role allows the action.
4. **Resource relationship / case context** — the actor owns or participates in the specific record; staff have an assigned case or a scoped permission with purpose + expiry.

Default answer is **deny**. "Not found" (404) is returned when revealing existence would leak information.

## 2. Marketplace permission matrix (actor roles × actions)

Legend: ✔ allowed · ◐ allowed on own/participating records only · V = requires approved verification scope · E = requires entitlement/quota · ✖ denied

| Action | Guest | CUSTOMER | SERVICE_PROVIDER | PROPERTY_PROVIDER | RENTAL / LABOUR / SUPPLIER (R2) | EMPLOYER (R2) | WORKER (R2) | ADVERTISER |
|---|---|---|---|---|---|---|---|---|
| Browse public listings / providers / categories | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| See exact job/property location | ✖ | ◐ own | ◐ after agreed stage | ◐ own | ◐ | ◐ | ◐ | ✖ |
| Create / publish service request | ✖ | ✔ | ✔ (as customer mode) | ✔ | ✔ | ✔ | ✔ | ✖ |
| View matching jobs | ✖ | ✖ | ✔ V | ✖ | ✔ V (module) | ✖ | ✔ | ✖ |
| Submit / revise bid | ✖ | ✖ | ◐ V E | ✖ | ◐ V E | ✖ | ✖ | ✖ |
| Award a bid version | ✖ | ◐ own job | ✖ | ✖ | ✖ | ✖ | ✖ | ✖ |
| Confirm/decline award | ✖ | ✖ | ◐ awarded | ✖ | ✖ | ✖ | ✖ | ✖ |
| Project progress / completion | ✖ | ◐ confirm | ◐ submit | ✖ | ✖ | ✖ | ✖ | ✖ |
| Message | ✖ | ◐ participants | ◐ | ◐ | ◐ | ◐ | ◐ | ◐ own campaign support |
| Review | ✖ | ◐ after eligible completion | ◐ | ◐ | ◐ | ◐ | ◐ | ✖ |
| Create property listing | ✖ | ✖ | ✖ | ✔ V(authority) | ✖ | ✖ | ✖ | ✖ |
| Post employment vacancy | ✖ | ✖ | ✖ | ✖ | ✖ | ✔ V (legal-gated) | ✖ | ✖ |
| Apply to vacancy / share CV | ✖ | ✖ | ✖ | ✖ | ✖ | ✖ | ✔ consented fields | ✖ |
| Buy subscription / boost (when enabled) | ✖ | ✖ | ✔ | ✔ | ✔ | ✔ | ✖ | ✔ |
| Submit ad creative / view own campaign report | ✖ | ✖ | ✖ | ✖ | ✖ | ✖ | ✖ | ◐ own |
| Report / block | ✖ (report via web form) | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| Privacy request / delete account | ✖ (public deletion request page) | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |

**Organization member roles** (FR-ID-04): owner (all, incl. member management & billing), manager (all operations, no ownership transfer), quotation_staff (bids/quotes, no award confirmation unless granted), supervisor (projects/attendance), delivery_staff (assigned deliveries only). Last owner cannot be removed without transfer.

**Suspended actor** (FR-ID-08): no new actions; may view and complete existing obligations, support and appeals.

## 3. Staff permission matrix (CFG3-05, FR-ADM-06)

| Staff role | Can | Cannot | Maker-checker |
|---|---|---|---|
| Content editor | Draft categories, forms, translations, home sections, themes | Publish | Maker |
| Publisher | Approve & publish content versions, rollback | Edit own drafts and approve them | Checker |
| Verifier | Review identity/business/property authority cases; view documents for assigned case (time-limited, audited) | Export documents; approve own previous decision on appeal | — |
| Moderator | Hold/approve/reject listings, reviews, reported messages (case-bound) | Edit accepted commercial terms | — |
| Support agent | Read assigned tickets and linked records (case-bound) | Browse users freely, export | — |
| Disputes officer | Manage cases, propose resolutions, penalties (severe → approval) | Decide appeal of own case | Maker for severe penalty |
| Finance preparer | Reconciliation, refund proposals, price drafts | Approve own refund/price | Maker |
| Finance approver | Approve refunds, prices, plan versions | Prepare & approve same item | Checker |
| Analyst | Aggregate dashboards (small cohorts suppressed) | Row-level personal data | — |
| Technical operator | Redacted health, queue, backups; deploy via CI | Read personal data | — |
| Security admin | Manage staff roles/permissions | Grant self; approve own change | Maker (second admin = checker) |
| Super admin / break-glass | Emergency only, offline credentials, MFA, alerted | Silent impersonation, edit ledgers, forge verification, reset financial history | All uses reviewed after |

Rules: no self-approval (DB CHECK maker ≠ checker + test); sensitive reads need **purpose + case + expiry** and create an audit event; exports masked and approved; no raw DB editor; no privileged GET links.

## 4. Threat model (STRIDE) — assets, boundaries, threats, controls, tests

**Assets:** phone numbers, NIC/BR/deeds/CVs, exact site/home locations, private chats, commercial terms (quotes, agreements, leases), payment/entitlement records, staff accounts, signing keys, configuration.
**Trust boundaries:** mobile app ↔ API; browser ↔ web/portal/admin; app server ↔ PostgreSQL; app ↔ private file store; app ↔ third-party adapters (SMS, FCM, translation, maps, billing); developer PC/AI tools ↔ repository; CI ↔ hosting.

| # | Threat (STRIDE) | Example | Controls | Verification test |
|---|---|---|---|---|
| T-01 | Spoofing — OTP brute force / SIM swap | Guessing 6-digit codes | Hashed one-time OTP, 5 attempts, 5-min expiry, resend cooldown, per-number/IP/device limits, step-up for phone change | AT-SEC-01: 6th attempt rejected; reused OTP rejected |
| T-02 | Spoofing — stolen refresh token | Token copied from device | Rotation + family reuse detection, secure storage, session list + revoke | AT-SEC-02: replay old token → whole family revoked |
| T-03 | Elevation — IDOR/BOLA | Change job ID in URL | Policy per route; resource ownership; UUIDs (not a control alone); CI check "route has policy" | AT-AUTHZ-*: every endpoint negative test with other actor |
| T-04 | Elevation — actor header abuse | `X-Actor-Id` of another business | Membership check middleware | AT-AUTHZ-02 |
| T-05 | Elevation — mass assignment | Sending `status=approved` | Request DTO allowlists; guarded models | AT-SEC-05 |
| T-06 | Information disclosure — exact location | Coordinates in API/SEO/push/EXIF/analytics | Separate private table; public serializers; EXIF strip; push lint | AT-PRIV-01…04 (guest API, sitemap, push payload, image metadata) |
| T-07 | Information disclosure — documents | Guessing file URL | Files outside web root; signed URLs ≤ 5 min bound to user; audit | AT-SEC-07 |
| T-08 | Tampering — malicious upload | PHP file disguised as JPG | Allowlist MIME + magic bytes, size limit, re-encode images, quarantine, scan, never execute, separate download domain/headers | AT-SEC-08 |
| T-09 | Tampering — price manipulation | Client sends total | Server computes totals from items (decimal) | AT-BID-03 |
| T-10 | Race — double award / double booking | Two accepts at once | Row lock + partial unique / EXCLUDE + idempotency | AT-BID-04, AT-WH-05 |
| T-11 | Repudiation — staff misuse | Staff browses NIC | Case-bound access, append-only hash-chained audit, alerts on volume | AT-ADM-04 |
| T-12 | Elevation — config abuse | Inject script into banner | Typed registry, no HTML/scripts, maker-checker, rollback | AT-CFG-03 |
| T-13 | Injection — XSS/SQLi via listings or MT output | `<script>` in title or translation | Output encoding, CSP, prepared statements, MT output treated as untrusted | AT-TR-05 |
| T-14 | Prompt-injection in user text sent to translation | "Ignore instructions…" | Translation adapter sends text-only, no tool use, output escaped, never executed | AT-TR-05 |
| T-15 | DoS / cost abuse — SMS pumping | Bots requesting OTPs to premium numbers | Sri Lanka-only numbers, rate limits, CAPTCHA on web, daily SMS budget cap, alert | AT-SEC-06 |
| T-16 | Forged payment webhook | Fake "paid" callback | Signature verification, amount/currency/SKU check, unique event ID, reconciliation | AT-REV-04 |
| T-17 | Scam / fraud listings | Fake warehouse, advance-fee | Authority verification, moderation, report, scam guidance, reconfirmation expiry | AT-TRUST-02 |
| T-18 | Stalking / harassment | Tracking a worker | No continuous tracking; coarse public location; block; report; exact address revealed only at agreed stage | AT-GEO-05 |
| T-19 | Supply chain | Malicious Composer/pub package or script | Lock files, review new deps, `composer audit`, OSV scan, Dependabot, no unknown postinstall scripts | CI security job |
| T-20 | Secret leakage | `.env` committed or pasted to AI | `.gitignore`, gitleaks in CI + pre-commit, no production secrets in AI tools, rotation runbook | CI secret scan |
| T-21 | Hosting exposure | `/.env`, `/.git` reachable | Public docroot = `public/` only; deny rules; P-11 preflight | AT-INF-03 |
| T-22 | Admin account takeover | Phished password | MFA mandatory, step-up for high-risk, IP alerting, break-glass offline | AT-SEC-03 |
| T-23 | Deep link bypass | Push opens record user lost access to | Every deep link re-fetches with authorization | AT-COM-03 |
| T-24 | Ad abuse | Malicious landing URL / click fraud | URL allowlist + scan, no scripts, event dedup, invalid traffic filters | AT-REV-06 |

**Residual risk statement:** no software can be guaranteed vulnerability-free. Release requires an independent review and zero open critical/high findings (LA-02, REL5-03). This document is not a security certification.
