# 14 — Business Operations Gap Assessment (Master Requirements Expansion, 2026-12-07)

Source: `docs/requirements/Master_Requirements_Expansion_2026-12-07.md` (owner, 2026-12-07), plus the owner's message of the same day:
support tickets in the app so users can reach the team; the website, app and system managed from the admin; paid adverts only after
the payment is checked, with invoices; the platform's income visible to the owner; users manageable by staff.

New requirement IDs **BOP-01 … BOP-14** (one per section 3–16 of the source) are added to the traceability matrix (doc 01).
Nothing existing is removed or weakened; where BOP overlaps an earlier requirement, the earlier ID stays and BOP is linked to it.

Status words used below: **Done** = merged with tests · **Partial** = some parts merged · **Planned** = already in doc 09 but not built
· **Missing** = not in any plan before today · **Blocked** = needs an owner decision or outside service.

---

## 1. Existing coverage against the addendum

| BOP | Area (source §) | Already covered by | Status today |
|---|---|---|---|
| BOP-01 | Architecture (§1) | ADR-001…017, OD-22/23: one Flutter app with two modes, one Laravel backend, one PostgreSQL DB, shared auth, en/si/ta | **Done** (foundation) |
| BOP-02 | Gap review (§2) | This document | **Done** |
| BOP-03 | Support & help centre (§3) | FR-COM-08 (tickets), FR-TRU-03…08 (complaints, disputes), FR-COM-05…07 (notifications), OD-18 (SLA) — tickets IW-042, IW-043, IW-035 | **Planned** (tickets, complaints). **Missing**: unique ticket numbers, priorities/escalation, reopen, CSAT rating, business hours / staff availability, FAQ + knowledge base, feature suggestions and bug reports, support analytics |
| BOP-04 | Central CMS & remote config (§4) | IW-021 settings registry (versions, maker-checker, schedule, rollback, ETag) **Done**; IW-026 feature flags, maintenance, minimum app version **Done**; IW-027 home sections + theme **Done**; IW-023 districts **Done**; IW-022 translations, IW-024 categories, IW-028 legal policy versions **Planned** | **Partial**. **Missing**: static pages, blog/news, contact information, banners as content items, app onboarding content, SEO metadata, preview for pages, website placements |
| BOP-05 | Advertising (§5) | FR-ADS-01…08, REV3-02…04, MOB-R03/R04, ADD-07 — ticket IW-071 | **Planned**. **Missing**: activation only after approval **and verified payment** (or an approved free campaign), renewals, warehouse/product/supplier ad types, advertiser self-service dashboard, attributable inquiries |
| BOP-06 | Subscriptions & entitlements (§6) | REV-C01…07, FR-REV-01…08, MOB-R01/R02/R06 — ticket IW-070 | **Planned**. **Missing**: discount codes, free trials and promo prices as admin items, churn report |
| BOP-07 | Finance & revenue (§7) | FR-PAY-01…08, REV-C06, REV3-06, FIN-* — tickets IW-072, IW-100 | **Planned** (payments, reconciliation). **Missing**: platform **expense** recording and categories, **manual bank-transfer verification**, cash-flow and net operational income reports, Excel/CSV/PDF exports, approval thresholds |
| BOP-08 | Invoices & billing (§8) | FR-PAY-05 (invoice/receipt/credit note), OD-01 (legal entity configurable) | **Planned** (inside IW-072). **Missing**: billing profiles, invoice numbering series, PDF + email delivery, in-app invoice list, resend, invoice audit history — needs its own ticket |
| BOP-09 | User & business management (§9) | IW-010…013 identity **Done**; IW-017 verification **Done**; IW-018 deletion, privacy requests, legal holds **Done**; IW-055 admin user management **Planned** | **Partial**. **Missing**: one 360° account page (subscriptions, ads, payments, complaints, tickets, sessions), staff-side session revocation for users, suspension + appeal flow from the account page |
| BOP-10 | Staff & access control (§10) | IW-014 staff MFA + step-up **Done**; IW-020 role matrix + maker-checker + audit viewer **Done**; break-glass commands **Done** | **Partial**. **Missing**: custom roles, Operations / Advertising / Marketing / Auditor roles, staff onboarding/offboarding pages, staff activity history page, assignment queues across modules |
| BOP-11 | Marketing & notifications (§11) | IW-018b marketing consent per channel **Done**; FR-COM-05…07 notification centre + preferences **Planned** (IW-034, IW-035); OD-10 SMS provider | **Partial**. **Missing**: campaign builder (segments by district, category, mode, plan), multilingual templates, scheduled sends, budgets and rate limits, delivery monitoring, email adapter |
| BOP-12 | Trust & safety (§12) | FR-TRU-01…08, TRUST5-*, IW-041/042/045; verification scope shown, no guarantee wording (IW-017) | **Partial** (verification done). Rest **Planned** |
| BOP-13 | Analytics & BI (§13) | FR-ADM-01/08, ADM5-03, ADM-UI01 — IW-056 | **Planned**. **Missing**: metric dictionary (definitions, observed vs estimated), DAU/MAU, churn, support and moderation metrics, API error metrics |
| BOP-14 | Operations & admin UX (§14–16) | Audit verify job **Done**; retention job **Done**; maintenance mode **Done**; OPS-01…04, LA-05, IW-110/120 **Planned**; ADM-UI01…06 **Planned** | **Partial**. **Missing**: system-status page (queues, failed jobs, storage, SMS/email delivery, backup age), incident register, global admin search, admin notifications |

## 2. Missing or incomplete requirements (to be built)

1. **Support centre** (BOP-03): tickets with reference numbers (e.g. `IW-T-2026-000123`), categories for customers and providers, priority, status
   (new, waiting for staff, waiting for user, resolved, closed, reopened), assignment and escalation, internal notes, conversation thread,
   attachments through the private file pipeline, SLA timers based on business hours, CSAT (1–5) after resolution, reopen window,
   feature suggestions and bug reports as ticket types, FAQ and knowledge base articles (en/si/ta) shown in app and website.
   **Live chat** = the ticket conversation refreshed every few seconds while open (polling). Shared hosting cannot keep WebSocket
   connections, so "live" is near-real-time, not instant; this is a stated limit, not a hidden one.
2. **Content management** (BOP-04): pages, blog/news, banners, onboarding slides, contact details, SEO title/description, website + app
   placements, draft → scheduled → published, preview, version history, rollback, cache clearing — on top of the existing versioned registry.
3. **Payments without a gateway** (BOP-07): the first payment method is **bank transfer / cash deposit with staff verification**
   (user uploads the slip, finance staff checks it against the bank statement, a second staff member approves above a configurable amount).
   No gateway is purchased; gateway adapters stay sandbox-only until approved (FR-PAY-01, OD-16, OD-19).
4. **Platform ledger** (BOP-07): append-only entries for income, expenses, refunds, adjustments; categories; never edited, corrected only by
   reversal; reports by day/month/year, by product (subscription / advert / other); cash flow; net operational income; CSV/Excel/PDF export.
5. **Invoices** (BOP-08): billing profile per customer/business, invoice series and numbers without gaps, line items, discount, tax lines
   (rates as settings, default none until the tax position is confirmed), due date, status, PDF, email and in-app copy, receipt on payment,
   credit note for corrections, full audit history. Platform invoices are separate from quotations between users and providers.
6. **Advert activation rule** (BOP-05): a campaign can go live only when (a) a staff member approved the artwork and content and (b) the
   linked invoice is paid and verified — or (c) a staff member marked it a free promotional campaign and a second staff member approved that.
7. **Admin 360° account view** (BOP-09), **custom staff roles + new roles** (BOP-10), **marketing campaigns** (BOP-11),
   **metric dictionary and dashboards** (BOP-13), **system status + incident register + global search** (BOP-14).

## 3. Architecture and database impacts

No rewrite. New modules follow the existing modular monolith (`app/Domain/<Module>`), thin controllers, services, policies, audit.

| Module | New tables (all UUID, UTC, money `numeric(14,2)`) |
|---|---|
| Support | `support_tickets` (reference, requester user + actor, type, category, priority, status, assignee, sla_due_at, first_response_at, resolved_at, csat), `support_messages` (author user/staff, body, internal flag), `support_attachments` (file_id), `support_categories`, `business_hours` (setting), `kb_articles` + versions (en/si/ta) |
| Content | `content_items` (type page/post/banner/onboarding/faq, slug, placement website/app, status, publish_at) + `content_versions` (localized body, SEO, hash) |
| Billing | `billing_profiles`, `invoice_series`, `invoices`, `invoice_lines`, `credit_notes`, `payments` (method bank_transfer/cash/gateway, reference, slip file_id, status, verified_by, approved_by), `receipts` |
| Ledger | `ledger_accounts` (income/expense/liability categories), `ledger_entries` (append-only, reversal_of, source type/id, amount, currency LKR) — DB trigger refuses UPDATE/DELETE, like the audit log |
| Revenue products | `plans`, `plan_versions`, `subscriptions`, `entitlement_grants`, `discount_codes`, `credit_ledger` (IW-070 as planned) |
| Ads | `ad_placements`, `advertisers`, `ad_campaigns`, `ad_creatives`, `ad_events` (deduplicated) (IW-071 as planned) + link campaign → invoice |
| Marketing | `campaigns`, `campaign_segments`, `message_templates` (localized), `deliveries` (status per channel) |
| Staff | `staff_roles` (custom, DB-defined), `staff_role_permissions`; permissions themselves stay a fixed list in code |
| Ops | `incidents`, job/queue health read from Laravel's failed-jobs table; no new secrets in the database |

Decisions to record (new ADRs when the ticket starts): ADR-018 ledger model (single-entry categories with append-only entries + reversals;
full double-entry only if the accountant asks), ADR-019 custom staff roles (roles become data, permissions stay code, separation-of-duty
pairs enforced in code), ADR-020 near-real-time support chat by polling, ADR-021 invoice numbering and PDF generation (server-side, no
external service).

## 4. API and mobile app impacts

- New API groups: `/support/tickets…`, `/help/articles…`, `/content…` (public, cached), `/billing/profiles`, `/invoices…` (own only, PDF via
  signed link), `/payments…` (slip upload, status), `/plans`, `/subscriptions`, `/ads/campaigns…` (advertiser), `/notifications…`.
- App (both modes): **Help & support** (FAQ search, my tickets, new ticket with screenshot, conversation, rate the answer, reopen),
  **Billing** (my invoices, pay by bank transfer + upload slip, receipts), provider **Plans** and **Promote / Advertise** screens,
  notification centre. Screens are built only after each API is contract-tested (CLAUDE.md §6b).
- Website: help centre and FAQ, pages/blog, ticket form for signed-in users, policy pages, account deletion page, invoice view.

## 5. Admin dashboard impacts

New navigation groups (shown only to staff with the permission; no empty or placeholder menus — ADM-UI06, source §15):
Support (queue, my tickets, SLA breaches, CSAT) · Content (pages, blog, banners, FAQ/KB, onboarding, SEO) · Users & businesses (360° view) ·
Billing (invoices, payments to verify, receipts, credit notes) · Finance (ledger, expenses, reports, exports) · Plans & promotions ·
Advertising (campaigns to approve, inventory calendar, performance) · Marketing (campaigns, templates, delivery) · Analytics · System status ·
Staff & roles (custom roles, onboarding/offboarding, activity).

## 6. Security and compliance dependencies

- Support staff see a user's data only through the ticket they hold (case-bound, like verification); internal notes never reach the user.
- No admin can see passwords, OTP codes, tokens or private conversations outside a held case (source §9; already true: OTPs are hashed, tokens hashed).
- Finance: maker-checker above a configurable amount; nobody approves their own payment, refund or adjustment; posted entries immutable.
- Card data never touches our servers (FR-PAY-02). Bank transfer slips are private files (scanned before staff can open them).
- Marketing sends only to people whose consent is on (IW-018b `ConsentService::has()`); transactional and marketing messages stay separate.
- Invoices and tax: real tax invoices need the legal entity and tax registration (**OD-01**, new **OD-26**). Until then invoices are produced
  only in local/test and staging, and production invoicing stays switched off.
- Google Play: digital benefits used inside the app (subscriptions, boosts) may require Play Billing (FR-PAY-01, REV3-05) — legal/policy review
  before production activation. Adverts sold to businesses and paid outside the app are reviewed in the same step.

## 7. Updated requirements traceability

BOP-01…BOP-14 are added to `01_Requirements_Traceability_Matrix.csv` (source "Master Requirements Expansion 2026-12-07"), each with its
related existing IDs, tickets and current status from section 1. The decision to adopt the document is **ADD-28**.

## 8. Proposed work packages (new IDs, added to doc 09)

| ID | Scope | Requirements | Depends on |
|---|---|---|---|
| IW-017m | App: provider verification screens with document upload | FR-ID-05/06 | IW-017 |
| IW-029 | Content CMS: pages, blog/news, banners, onboarding, contact info, SEO, placements, preview, versions, rollback | BOP-04, FR-ADM-05 | IW-021, IW-022 |
| IW-043 (expanded) | Support tickets: reference numbers, categories, priority, assignment/escalation, internal notes, conversation, attachments, SLA with business hours, CSAT, reopen, suggestion/bug types (app + web + admin) | BOP-03, FR-COM-08 | IW-016, IW-020 (no longer waits for IW-042) |
| IW-047 | Help centre: FAQ + knowledge base (en/si/ta), search, linked from new-ticket form | BOP-03 | IW-029 |
| IW-057 | Admin 360° account and business view, staff-side session revoke, suspension + appeal entry | BOP-09, FR-ADM-02 | IW-055 |
| IW-058 | Custom staff roles, new roles (Operations, Advertising, Marketing, Auditor), staff onboarding/offboarding, activity history | BOP-10 | IW-020 |
| IW-073 | Platform ledger: income/expense categories, append-only entries, reversals, expenses, reports, CSV/Excel/PDF export, approval thresholds | BOP-07, REV-C06, REV3-06 | IW-020 |
| IW-074 | Billing: billing profiles, invoice series, invoices, PDF, email/in-app delivery, receipts, credit notes, **bank-transfer slip verification** with maker-checker | BOP-08, FR-PAY-05/06 | IW-073, IW-016, OD-01 for production |
| IW-075 | Discount codes, promotional prices, free trials | BOP-06 | IW-070 |
| IW-076 | Marketing campaigns: segments, multilingual templates, schedules, budgets, rate limits, delivery monitoring, email adapter | BOP-11 | IW-035, IW-018b |
| IW-077 | Metric dictionary + analytics dashboards (growth, DAU/MAU, districts, categories, funnel, revenue, churn, support, moderation, API errors) | BOP-13 | IW-056 |
| IW-121 | System status page, failed jobs, storage, delivery status, backup age, incident register, global admin search, admin notifications | BOP-14 | IW-020 |

Existing tickets IW-070 (plans), IW-071 (ads) and IW-072 (gateway sandbox) stay; IW-071 gains the activation rule in section 2 item 6.

## 9. Development order and dependencies (recommended)

1. **Finish foundations:** IW-017m → IW-022 translations → IW-024 categories → IW-025 forms → IW-028 legal policies + company settings (OD-01 stays configurable).
2. **Support first** (owner priority): IW-029 CMS → IW-043 support tickets (app + website + admin) → IW-047 help centre → IW-035 notification centre (in-app + push adapter; email adapter behind OD-24).
3. **Money:** IW-073 ledger → IW-074 invoices + bank-transfer verification → IW-070 plans → IW-071 ads (home banners and sponsored profiles first) → IW-075 promotions.
4. **Marketplace core:** IW-030…046 (profiles, search, jobs, quotes, award, projects, messaging, reviews, disputes) with app screens IW-061…065.
5. **Surfaces and control:** IW-050 website, IW-051 provider portal, IW-055/057 user management, IW-058 staff roles, IW-056/077 analytics, IW-076 marketing, IW-121 operations.
6. **Launch track:** IW-008 staging, IW-110 load/restore, IW-111 independent security review, IW-112 store, IW-113 usability, IW-114 pilot.

Why money before the marketplace core: the owner asked for invoices, payment checks and income first, and home-banner adverts do not need
marketplace listings. Featured listings and promoted jobs follow the marketplace core. The owner may reorder steps 2–5; that is a
business priority, and the technical dependencies in section 8 still hold.

## 10. Acceptance criteria and testing strategy

Every ticket keeps CLAUDE.md §4 (contract first, positive + negative authorization, concurrency, three languages, real test run, CI green).
Additional acceptance checks per area:

- Support: user A cannot read user B's ticket (404); support agent without the ticket cannot open its attachments; internal note never in API
  output; SLA due time skips non-business hours; reopen only within the window; CSAT once per resolution.
- CMS: draft never visible publicly; scheduled item appears at its time; rollback restores the previous version; page HTML is sanitised.
- Ledger: UPDATE/DELETE on posted entries refused by the database; reversal nets to zero; report totals equal the sum of entries; money never float.
- Billing: invoice numbers unique and gap-free under concurrent creation; paid invoice cannot be edited (credit note instead); slip approval above
  the threshold needs a second staff member; the same payment cannot be verified twice (idempotent).
- Ads: campaign never visible before approval + verified payment; expired campaign invisible; sponsored label always shown; clicks deduplicated.
- Marketing: no send to a person without consent; budgets and rate limits stop a campaign; unsubscribe works in one tap.
- Manual QA steps for the owner (Windows) accompany each PR, as today.

## 11. Impact on existing branches and pull requests

All earlier PRs (#5…#27) are merged; there are no open feature branches. Nothing merged is changed by this assessment.
IW-043 changes dependency (it no longer waits for disputes IW-042); IW-071 gains the payment-before-activation rule; IW-072 keeps gateways
sandbox-only and invoices move to IW-074. Open Dependabot PRs #1–#4 are reviewed separately.

## 12. Production launch blockers

Existing (unchanged): OD-01 legal entity · OD-03 hosting confirmation · OD-06 independent security review · OD-10 SMS provider ·
OD-11 off-site backup · OD-12 malware scanning (also blocks support attachments and payment slips) · OD-13 Play account · OD-16 prices ·
OD-17 retention (legal review) · OD-18 support staffing and SLA · OD-19 monthly budget.

New owner decisions (proposed, **not decided**):

| ID | Decision needed | Why it blocks |
|---|---|---|
| OD-24 | Email sending: host mailbox (SMTP) or an email provider; sender address | Invoice, receipt and ticket emails |
| OD-25 | Payment methods at launch: bank account for transfers (name, bank, branch); whether any gateway later | Bank-transfer verification needs the account details shown to payers |
| OD-26 | Tax position of the legal entity (e.g. VAT/SSCL registration) and invoice wording, with an accountant | Real tax invoices |
| OD-27 | Who is support, finance checker and finance approver (at least two people for maker-checker) | Separation of duties cannot be met by one person |

Technical blockers already known: live chat is near-real-time (polling) on shared hosting; PDF generation must work on the host
(checked during IW-004 preflight).
