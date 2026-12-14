# 02 — Contradictions, Risks and Owner Decisions (WP-00)

Status: **Draft for owner review** · Prepared 2026-12-06 · Baseline: V5.0 (with retained V4, V3, V2-Mobile, V2-Admin)
Precedence rule applied: explicit V5 → V4 → V3 → V2 (V5 §01). Nothing below is approved until the owner signs §5.

> **Update 2026-12-06:** the repository was empty, so `CLAUDE.md` and `docs/IMPLEMENTATION_ADDENDUM.md` were created by Claude at the owner's request. Decisions made after this register are in the addendum (ADD-01…13), which takes precedence.

---

## 1. Contradictions and ambiguities in the specification

| # | Conflict / ambiguity | IDs involved | Proposed resolution (needs owner OK) |
|---|---|---|---|
| C-00 | ~~Addendum and CLAUDE.md unread~~ — resolved: both created (ADD-01, ADD-02). | — | Closed 2026-12-06. |
| C-01 | Provider bottom tabs (Home / Find Jobs / Bids / Projects / Messages) vs V5 "consistent bottom navigation (Home, Search, Post, Activity, Messages)". | UX-03 vs UX5-02, P3-02 | V5 prevails: one bottom bar for every mode. Provider destinations (Find jobs, Bids, Projects, Inventory) live inside **Home** (mode dashboard) and **Activity** (tabs). |
| C-02 | Release order: V2 puts property nowhere; V3/V5 put property listings in R1b, leases in R2. Employment new in V5 (R2). | BR-06 vs P3-04, REL5-02 | Use REL5-02: R0 → R1 → R1b → R2 → R3. Already applied in RTM. |
| C-03 | "Private S3-compatible media storage" vs "Exclusive Hosting is the only authorized hosting" and "no unapproved purchases". The shared plan does not advertise S3 storage. | ARC-04, SEC-05, TRUST5-04 | ADR-007: storage behind a `FileStore` interface. Pilot/dev = private disk **outside the web root** on the host with short-lived signed routes. S3-compatible bucket only after owner approves a vendor. |
| C-04 | Malware scanning required for every upload; shared hosting is unlikely to provide a ClamAV daemon. | SEC-05, TRUST5-04, SAFE3-01 | Uploads stay in quarantine (not downloadable by other users) until scanned. Options: (a) ClamAV if the host offers it, (b) paid scanning API, (c) disable non-image uploads in pilot. Owner decision OD-12. |
| C-05 | RPO 15 min / RTO 4 h (NFR-04) vs shared host daily backups. | NFR-04 vs INF-05 | Pilot uses INF-05 (RPO 24 h, RTO 8 h). NFR-04 applies only to scaled/paid launch, likely after VPS migration. |
| C-06 | 99.9 % / 300 concurrent (NFR-01/02) vs pilot 99.5 % / 50 concurrent (INF-04). | NFR-01/02 vs INF-04 | V3 §01 already says pilot targets apply to pilot only. Never claim either as achieved without a load report. |
| C-07 | Maker-checker with **two distinct approvers** for prices, refunds, policies and privileges — the owner is currently solo. | CFG3-04, ADM-UI04, REV-C07, REL5-01 | Build the workflow; keep affected production actions **disabled** until a second named approver exists. |
| C-08 | Organization-owned store accounts (LA-03) vs practical speed. A personal Google Play account created after 13 Nov 2023 must run a closed test with ≥12 testers opted in for 14 continuous days before production access. An organization account needs a D-U-N-S number. | LA-03, ARC-05 | Recommend an **organization** Play account in the legal operator's name (also satisfies ARC-05 ownership). Start D-U-N-S early. Run a closed test either way (UX5-04 needs real testers anyway). |
| C-09 | Optional AdMob in mobile ads vs "No third-party ad SDK by default". | MOB-R04 vs FR-ADS-08 | No AdMob in R1. Direct/managed campaigns only. Revisit after privacy, consent and store review. |
| C-10 | Only one Supervisor process on the plan; production and staging each need a queue worker. | ARC-03, INF-01, GEO-03 | Production gets the Supervisor worker. Staging uses `schedule:run` with `queue:work --stop-when-empty` (ARC-03 allows batch processing in pilot). Confirm cron frequency (OD-09). |
| C-11 | Real-time chat expectation vs "no shared-host WebSocket dependency". | FR-COM-03, ARC-04 | Push notification + authenticated incremental polling with backoff (as specified). Explain "near real-time" in UX copy; no WebSocket in R1. |
| C-12 | Admin UI technology: "Laravel-rendered admin (Filament optional after compatibility/security review)". | TECH3-01, SUR-03 | ADR-005 proposes Blade + Livewire first-party stack with our own policy layer; Filament evaluated in IW-020 spike only if its version supports Laravel 13 and passes review. |
| C-13 | API path shorthand `/v1/...` vs `/api/v1/...`. | INT-05 vs API-*, TECH3-03 | One API: `https://api.ironworks.lk/api/v1/...` (V3 §01). |
| C-14 | V2 BR-01 says customers find "verified steel services"; V5 says verification is scoped, never blanket "trusted". | BR-01 vs TRUST5-01 | Use "verification scope + last checked date" wording everywhere. No generic "Verified" badge without scope. |
| C-15 | Labour (FR-LAB) vs employment (WORK5) vs service requests — three different things that users may confuse. | WORK5-01, FR-LAB-*, FR-JOB-* | Separate entities and separate Post choices: "Get work done" (service request), "Hire a team" (labour, R2), "Post a vacancy" (employment, R2, legal-gated). |
| C-16 | Public provider phone numbers: FR-DIS-03 card lists "message / request quote"; TRUST5-03 says contacts masked by default; SUR-01 forbids personal phones publicly. | FR-DIS-03/04, TRUST5-03, SUR-01 | Contact only through in-app messages until the provider opts to publish a business number; personal numbers never public. |
| C-17 | Machine translation required for listings (TR5-02) vs no unapproved purchases and processor/privacy review (TR5-03, PRIV-05). | TR5-02/03 | Build the translation pipeline with a **null provider** (shows original + "translation pending"). Enable a real provider after OD-07. |
| C-18 | Geo boundary dataset needs a licence and attribution. | GEO-01 | Seed province/district from a reviewed list (25 districts / 9 provinces, owner-checked). Towns and boundary polygons only from a licensed dataset (OD-08). |
| C-19 | Spec dates (V2 04-Dec-2026, V3–V5 06-Dec-2026) and PDPA amendment No. 22 of 2025 — commencement of provisions must be confirmed. | LEG-08, PRIV-* | Counsel to confirm before pilot. No legal claim in product copy. |
| C-20 | Laravel version: Laravel 13 receives security fixes until Q1 2028; Laravel 14 expected ~Q1 2027. | TECH3-01 | Pin Laravel 13 now; schedule an upgrade ticket after Laravel 14 is stable and the host supports its PHP minimum. |

## 2. Risk register

Scale: L = likelihood, I = impact (1 low – 3 high).

| # | Risk | L | I | Mitigation | Owner |
|---|---|---|---|---|---|
| R-01 | Shared hosting cannot run PostgreSQL version / extensions, cron each minute, queue worker, or outbound HTTPS the app needs. | 2 | 3 | Run the hosting preflight (doc 03) **before** any build depends on it. Exit criteria: migrate to VPS (owner approval needed for purchase). | Owner + Claude |
| R-02 | Scope is very large for a solo owner; risk of half-finished modules. | 3 | 3 | Strict release gates; one ticket per branch; R1 pilot limited to core service requests + directory + alerts. | Owner |
| R-03 | Security defects (IDOR/BOLA, token reuse, file exposure) in a marketplace holding NIC/BR documents. | 2 | 3 | Deny-by-default policies, negative auth tests per endpoint, independent pentest before public launch. | Reviewer |
| R-04 | No second reviewer → maker-checker and REL5-01 gates cannot be met. | 3 | 3 | Name an independent reviewer (paid or partner) before pilot. | Owner |
| R-05 | SMS OTP cost abuse (toll fraud / enumeration). | 2 | 2 | Per-number, per-IP and per-device throttles, daily spend cap at provider, CAPTCHA fallback on web. | Claude |
| R-06 | Sinhala/Tamil quality: machine or inexperienced translation damages trust. | 2 | 3 | Native reviewers for glossary and critical strings; no silent fallback for critical terms. | Owner |
| R-07 | Fake listings / scams. | 3 | 3 | Moderation queue, attestation, reconfirmation expiry, report/block everywhere, scam guidance before sharing money. | Owner/support |
| R-08 | Location privacy leak (exact site/home address in API, SEO, push, EXIF). | 2 | 3 | Separate private location table; public serializers tested; EXIF strip; push payload lint test. | Claude |
| R-09 | Google Play rejection (data safety, UGC moderation, deletion URL, target SDK). | 2 | 2 | Store checklist (doc 10); verify current rules at submission. | Owner |
| R-10 | Billing policy breach (selling digital entitlements outside Play Billing). | 2 | 3 | Live billing flag off until store/legal review; Play Billing for digital goods on Android. | Owner |
| R-11 | Single person holds all credentials (bus factor). | 3 | 3 | Owner-controlled credential register, break-glass account, named backup operator (LA-05). | Owner |
| R-12 | AI-generated code accepted without review. | 2 | 3 | CLAUDE.md rules, CI gates, owner reviews diff, independent review for auth/finance/privacy. | Owner |
| R-13 | Data residency: host data centre outside Sri Lanka → cross-border transfer duties. | 2 | 2 | Counsel review (PRIV-05); record processor locations in doc 11. | Owner/counsel |
| R-14 | Budget overrun on paid APIs (SMS, maps, translation). | 2 | 2 | Quotas and spend caps per adapter; monthly cost review (ADM5-03). | Owner |
| R-15 | Affiliation conflict (Real Engineering) perceived as preferential. | 1 | 2 | Same verification rules, no ranking boost, audit of ranking factors. | Owner |
| R-16 | iOS cannot be built from Windows. | 3 | 1 | Android first (as instructed); iOS later via macOS or approved cloud build. | Owner |

## 3. Assumptions made in this package (please confirm or correct)

1. PostgreSQL is the single database engine (ARC-01) — subject to hosting preflight.
2. Laravel serves API, public website, portal and admin from **one codebase** with separate route groups, guards and subdomains.
3. Flutter is used only for Android/iOS apps — not for the public website.
4. Android minimum version decided after audience data; working assumption Android 8.0 (API 26)+, target API as Play requires at submission (currently API 36 per Play target-level rule — verify then).
5. R1 pilot covers a few districts chosen by the owner, service categories families A–F only, with G–J seeded but disabled.
6. All prices in the spec are illustrative; no price is shown to users until the owner approves.

## 4. Owner decisions required (blocking items marked ●)

| # | Decision | Needed before | Recommendation |
|---|---|---|---|
| OD-01 ● | Legal operator entity, IP ownership, who signs store/merchant contracts | IW-112, any store account | Company (e.g., Algorithm Think Digital (Pvt) Ltd or a new entity) — counsel to confirm |
| OD-02 ● | Approve WP-00 baseline, architecture (doc 04) and ADR-001…010 | IW-002 | — |
| OD-03 ● | Authorise hosting preflight on Exclusive Hosting and confirm plan/login/SSH availability | IW-004 | Yes; read-only tests on a throwaway subdomain |
| OD-04 | Brand: logo, palette (proposed Midnight Steel / Forged Copper), app name in si/ta | IW-009 | Approve prototype first |
| OD-05 ● | Launch districts and which category families are activated in pilot | IW-024 | 2–3 districts; families A–F |
| OD-06 ● | Independent reviewer / second approver (security, finance, release) | Pilot | Contract a reviewer |
| OD-07 | Translation provider and native reviewers (si, ta) | Enabling TR5-02 | Shortlist in doc 11; null provider until then |
| OD-08 | Maps / geocoding provider and geo dataset licence | IW-023, IW-061 | Manual district/town first; map later |
| OD-09 | Hosting cron frequency and Supervisor use confirmed in writing by host | IW-034 | Ask support ticket (template in doc 03) |
| OD-10 ● | SMS OTP provider (sandbox first) | IW-011 staging | Local SL gateway with sender-ID approval |
| OD-11 | Off-site backup destination | Pilot | Low-cost S3-compatible bucket, encrypted |
| OD-12 | Malware scanning approach | Enabling document uploads | Host ClamAV if available; else scanning API |
| OD-13 | Google Play account type (organization vs personal) | IW-112 | Organization (D-U-N-S) |
| OD-14 | Employment module legal review and timing | IW-094 | R2 after counsel |
| OD-15 | Property listing proof rules and lease process | IW-080 | Counsel + owner |
| OD-16 | Plan prices, free quotas, boost prices, ad rate card | Live billing | Keep off at pilot. **Owner direction 2026-12-07 (ADD-40):** ad prices, places and rules are entered by staff in the admin (no fixed rate card in code); the amounts themselves are still the owner's to set |
| OD-17 | Data retention schedule, age eligibility (18+ proposed) | IW-018 | Counsel |
| OD-18 | Support staffing and SLA (3 languages) | Pilot | Named support + backup |
| OD-19 | Monthly operating budget for SMS, maps, translation, storage, email, push | Pilot | See doc 11 |
| OD-20 | ~~Admin UI approach~~ — decided by Claude under delegation: Blade + light JS (ADD-13) | — | Closed |
| OD-21 | ~~Addendum precedence~~ — addendum first (ADD-01) | — | Closed |
| OD-22 | ~~Mobile delivery~~ — owner chose **A: Flutter** on 2026-12-06 (ADD-14, doc 12) | — | Closed |

## 5. Approval

| Role | Name | Decision | Date |
|---|---|---|---|
| Product owner | | ☐ Approve WP-00 ☐ Approve with changes ☐ Reject | |
| Independent technical reviewer | | | |

## Owner decisions added after WP-00

| ID | Decision | Date | Record |
|---|---|---|---|
| OD-23 | Single Flutter app with Customer Mode and Service Provider Mode on one account; same backend, database and admin. | 2026-12-06 | ADR-017, ADD-20 |
| OD-23 P-1 | *Open:* confirm the navigation interpretation — five UX5-02 bottom slots kept in both modes, with mode-specific content and a header mode switch. | — | ADR-017 §5 |

## Owner directions recorded 2026-12-07 (status legend)

**Decision status:** *Proposed direction* = owner's chosen direction, not yet final · *Approved* = final owner decision · *Pending* = waiting for owner/external input.
**Implementation readiness:** what the code can already do safely. **Production activation:** whether it is live; nothing below is active in production (no production exists yet).

| ID | Owner direction (2026-12-07) | Decision status | Implementation readiness | Production activation |
|---|---|---|---|---|
| OD-03 | Keep the existing **Exclusive Hosting Multi-Exclusive** plan as the initial hosting candidate. No VPS, dedicated IP or extra services without approval. | Proposed direction; compatibility **pending** provider confirmation + read-only preflight | Preflight command ready (`ironworks:preflight`); support-ticket text in 03 §3.2 | Not active. Not verified. Nothing purchased. |
| OD-10 | Evaluate **Notify.lk** first; **Text.lk** and **Send.lk** as alternatives. Keep a provider-independent SMS gateway. Synthetic numbers + fake SMS only in local/testing. | Proposed direction; final provider **pending** | `SmsGateway` interface; fake (local/testing only) and fail-closed null gateway; OTP limits per number/IP and daily cap. Notify.lk adapter written and tested with fakes (IW-105, ADD-89), off. To add when chosen: sandbox check, SMS budget alerting, delivery-receipt monitoring, credentials only in server `.env` | Not active. No account created, no API key. |
| OD-12 | Prefer **ClamAV** if Exclusive Hosting supports application-level scanning; otherwise evaluate a privacy-preserving commercial scanner. Fail-closed quarantine; never release unscanned files; no confidential documents to an external scanner without reviewing its data-protection and retention terms. | Proposed direction; **pending** host confirmation | `MalwareScanner` adapter; null scanner keeps everything quarantined; file uploads module switched off by default (IW-016/026) | Not active. Uploads stay off in production until a scanner is verified. |
| OD-06 | Independent **human** security assessment is mandatory before public launch: mobile, API authorization, authentication/MFA, private files, payment integrity, infrastructure, data protection. | **Approved** (requirement); reviewer appointment **pending** | Review checklist items tracked per PR ("independent reviewer required") | Launch gate: no public launch without the signed review. |
| OD-04 | Brand **IRONWORKS.LK**; one Flutter app with Customer Mode and Service Provider Mode (OD-23); visual direction **industrial orange, charcoal, light grey, white**. Final logo and guidelines need owner approval. | Proposed direction (name + palette); logo/guidelines **pending** | Theme tokens are admin-editable with contrast checks (IW-027); default palette to be moved to the orange/charcoal direction in the next theme change, contrast-checked | Not active. |
| OD-05 | Pilot districts **Colombo, Gampaha, Kalutara**. Nationwide support for **all 25 districts** from the start; district availability configurable in admin. | Proposed direction | Planned in IW-023 (geo: 9 provinces, 25 districts, admin on/off per district) | Not active. |
| OD-01 | Legal ownership **pending**. Do not hardcode an unconfirmed legal entity. Company details, registered address, tax and billing details and legal notices must be configurable and protected. | Pending | Rule adopted: no entity name in code; company/legal fields become typed, approval-controlled settings (IW-028 legal CMS); tax IDs not public | Not active. |
| OD-17 | Configurable, privacy-first **retention framework**: scheduled deletion, anonymisation, legal holds, backup expiry, account deletion, auditable admin. Provisional periods below; **legal review required before production**. | Proposed direction (periods provisional) | Planned in IW-018 (retention jobs, legal hold, deletion/anonymisation) | Not active. |

**OD-17 provisional retention periods (to be confirmed by counsel):** expired OTP challenges 24 h · expired tokens 30 days · failed-login records 90 days · application logs 30 days · security logs 12 months · audit logs 24 months · rejected verification files 30 days · deleted-account recovery window 30 days · expired advertisements 90 days · backups 30 days. No unnecessary precise location history. Verification documents only while necessary. Financial records and disputes follow applicable legal obligations (period set after legal review).

### Proposed owner decisions from the Master Requirements Expansion (2026-12-07, doc 14) — **open, not decided**

| ID | Decision needed | Blocks | Claude's suggestion |
|---|---|---|---|
| OD-24 | Email sending: host mailbox (SMTP) or an email provider; sender address | Invoice, receipt, ticket emails in production | **Owner decided 2026-12-07: hosting email (SMTP).** Mailbox/sender address and SMTP check in the host preflight; credentials only in the server `.env`, never in admin settings or Git |
| OD-25 | Payment methods at launch: bank account for transfers; any gateway later | Showing payment instructions; IW-074 production | **Owner decided 2026-12-07: bank transfer; bank details entered by staff in the admin** (approval-controlled settings, no account numbers in code). Gateway later, only with approval |
| OD-26 | Tax position (e.g. VAT/SSCL registration) and invoice wording, with an accountant | Real tax invoices | Tax lines configurable, default none, production invoicing off until confirmed |
| OD-27 | Named support staff, finance checker and finance approver (two different people) | Separation of duties in production | At least two staff accounts before paid features go live |

Owner direction 2026-12-07: put as much as possible into admin-editable settings so it can be changed later without a developer (secrets and credentials excepted — they stay in the server `.env`).

Owner decision 2026-12-07 (payments): offer only methods useful in Sri Lanka — bank transfer, cash deposit, LankaQR, each switchable for app and website from the admin. **No PayPal, KOKO or PayHere.** Any future gateway needs a new owner decision.
