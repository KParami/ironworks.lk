# 08 — Screen Inventory, Service Seeds and Localization Plan

Status: **Draft for prototype + owner review.** IDs: UI3-01/02, UX-01…08, UX5-01…04, P3-02, SUR-01…04, ADM-UI01…06, CFG3-03, CAT-01/06, LOC-01/02, TR5-01…05, GEO-01, BRAND-05.

## 1. State rule for every screen (UX-07, UI3-01)
Each screen below must define: **loading · empty · error (with retry) · offline · permission denied/restricted · validation · success/confirmation**. Destructive actions need confirmation. Status uses text + icon, never colour alone. Sponsored and verification labels look different.

Release column: R1, R1b, R2, R3. "Gate" = built but hidden behind a feature flag until its gate passes.

## 2. Mobile app (Flutter) — SUR-02

### 2.1 Shared / onboarding / account
| ID | Screen | Rel |
|---|---|---|
| M-001 | Splash + config load (cached last-known-good) | R1 |
| M-002 | Language choice (en/si/ta) — before sign-up, changeable anytime | R1 |
| M-003 | Guest home (two big journeys + shortcuts) | R1 |
| M-004 | Phone entry (+94, local format) | R1 |
| M-005 | OTP entry (resend timer, attempts) | R1 |
| M-006 | Terms & privacy acceptance (versioned; separate marketing opt-in) | R1 |
| M-007 | Account purpose (find work / get work done / both) | R1 |
| M-008 | Individual / business details | R1 |
| M-009 | Location (manual district/town; optional GPS) | R1 |
| M-010 | Role activation (provider, property, supplier…) | R1 |
| M-011 | Verification submission & status (scope, expiry, more-info, appeal) | R1 |
| M-012 | Profile / business switcher (activated roles only) | R1 |
| M-013 | Organization members & invitations | R1 |
| M-014 | Sessions & devices (revoke) | R1 |
| M-015 | Privacy centre (access, correction, export, delete; location & notification permissions) | R1 |
| M-016 | Notification settings (per category, radius, quiet hours, digest, marketing opt-in) | R1 |
| M-017 | Forced update / maintenance notice | R1 |
| M-018 | Help, safety guidance, scam warning | R1 |
| M-019 | Policies viewer (versions, effective date) | R1 |

### 2.2 Discovery & customer
| ID | Screen | Rel |
|---|---|---|
| M-020 | Home (mode-aware dashboard; sponsored slots labelled) | R1 |
| M-021 | Search with tabs: Services · Jobs · Equipment · Labour · Materials · Warehouses · Businesses (tabs hidden until module enabled) | R1/R1b/R2 |
| M-022 | Filters (district, radius, availability, price basis, rating, verification scope) | R1 |
| M-023 | Results list + optional map toggle; low-data mode | R1 |
| M-024 | Provider profile (public projection) | R1 |
| M-025 | Saved items & saved searches | R1 |
| M-026 | Post chooser (Get work done · Direct quote · Property · Rental · Labour · Material RFQ · Vacancy) | R1 (+gated) |
| M-027 | Guided service request form (dynamic, draft autosave, progressive fields) | R1 |
| M-028 | Attachments upload (progress, retry) | R1 |
| M-029 | Review & privacy preview before publish | R1 |
| M-030 | Publish result / moderation hold | R1 |
| M-031 | My requests (Activity tab) | R1 |
| M-032 | Request detail: bids list, questions, inspection requests | R1 |
| M-033 | Bid compare (up to 4, equivalent components, exclusions) | R1 |
| M-034 | Award confirmation (exact version) | R1 |
| M-035 | Direct RFQ to a provider | R1 |

### 2.3 Provider
| ID | Screen | Rel |
|---|---|---|
| M-040 | Provider dashboard (inside Home) | R1 |
| M-041 | Matching jobs list (with match factors) | R1 |
| M-042 | Job detail (approx location) + save/hide/report/question | R1 |
| M-043 | Quote builder (items, units, rates, exclusions, validity, attachments) | R1 |
| M-044 | My bids (versions, status) | R1 |
| M-045 | Provider profile editor (services, areas, availability, pricing, portfolio) | R1 |
| M-046 | Plan / entitlements / remaining credits (purchase hidden while billing off) | R1 (gate) |
| M-047 | Boost / promotion selection + preview + status | R1 (gate) |

### 2.4 Projects, messaging, trust
| ID | Screen | Rel |
|---|---|---|
| M-050 | Project workspace (scope, milestones, team, files) | R1 |
| M-051 | Progress update / delay / change request | R1 |
| M-052 | Completion submit / confirm / correction | R1 |
| M-053 | External payment declarations | R1 |
| M-054 | Conversations list | R1 |
| M-055 | Chat thread (activity card, attachments, report, block) | R1 |
| M-056 | Notification centre | R1 |
| M-057 | Review write / view / respond | R1 |
| M-058 | Report / complaint / safety report form | R1 |
| M-059 | Case / dispute / appeal detail | R1 |
| M-060 | Support tickets | R1 |
| M-061 | Translation view (original ↔ translated, report translation) | R1 |

### 2.5 Property (R1b / R2)
M-070 property search & filters · M-071 map/list · M-072 property detail · M-073 compare (≤4) · M-074 save alert · M-075 inquiry form · M-076 viewing calendar & request · M-077 owner dashboard · M-078 create/edit listing · M-079 preview · M-080 authority verification · M-081 moderation status · M-082 inquiry inbox · M-083 offer versions (R2) · M-084 lease workspace (R2) · M-085 handover/renewal/end (R2) · M-086 report listing.

### 2.6 R2 modules (gated)
Equipment: M-090 tool list/detail · M-091 reservation request · M-092 provider inventory & calendar · M-093 handover/return/damage. Labour: M-095 labour request · M-096 offers & selection · M-097 assignment & attendance · M-098 timesheets. Materials: M-100 product catalogue · M-101 RFQ · M-102 supplier quote compare · M-103 orders & deliveries · M-104 stock (supplier). Employment: M-110 vacancy search · M-111 vacancy detail · M-112 apply (choose data to share) · M-113 my applications · M-114 post vacancy (employer) · M-115 candidates & interviews · M-116 offers.

### 2.7 Advertiser / billing (R1 foundation, gated)
M-120 plan compare · M-121 checkout/pending/result · M-122 subscription & invoice history · M-123 campaign status & report · M-124 advertise enquiry.

## 3. Public website (ironworks.lk, Laravel SSR) — SUR-01
W-001 home (two journeys) · W-002 category browse · W-003 district browse · W-004 search results · W-005 provider public page · W-006 public job projection (approx area only) · W-007 property listing public page (R1b) · W-008 material/equipment pages (R2) · W-009 vacancy pages (R2) · W-010 sign in / sign up (web OTP) · W-011 help & safety · W-012 pricing (only approved info) · W-013 advertise enquiry form · W-014 policy pages (versioned, 3 languages) · W-015 account deletion request · W-016 app download links (only when live) · W-017 expired/removed listing status page · W-018 contact/support · W-019 report content form. SEO: canonical + hreflang, sitemap of approved public pages only, noindex for authenticated/staging, no fabricated reviews/structured data.

## 4. Provider / business portal (portal.ironworks.lk) — SUR-04
P-001 dashboard · P-002 business profile · P-003 services & areas · P-004 listings · P-005 matching jobs · P-006 quote builder (desktop) · P-007 bids · P-008 projects · P-009 messages · P-010 staff & roles · P-011 subscriptions/entitlements (gated) · P-012 ads/campaigns (own) · P-013 reports (own) · P-014 property listings & inquiries (R1b) · P-015 inventory (R2) · P-016 applications/candidates (R2) · P-017 customer web activities (customers manage own requests).

## 5. Admin console (admin.ironworks.lk) — SUR-03, ADM-UI02, CFG3-03, UI3-02
| Area | Screens |
|---|---|
| A-01 Overview | KPI dashboard (ADM5-03 funnel; metric definitions; small cohorts suppressed), alerts |
| A-02 Users & verification | user/actor search (masked), detail, roles, restrictions; verification queue; case detail with purpose-bound document viewer; appeals |
| A-03 Catalogue & forms | category tree, labels per locale, synonyms, import (preview/validate/publish/rollback), form builder, versions |
| A-04 Locations | provinces/districts/towns, map preview, radius bounds |
| A-05 Translations | UI strings, glossary, translation queue (pending/translated/reviewed/rejected/outdated/failed), compare, retry, quotas, rollback |
| A-06 Marketplace ops | jobs/RFQs, bids, projects, moderation queue, listing quality, duplicates |
| A-07 Property | listing queue, authority review, inquiries/viewings/leases timelines, fraud reports |
| A-08 Rental / Labour / Materials / Employment | per module (R2) |
| A-09 Trust & support | reports, cases, disputes, penalties, appeals, support tickets, SLA queue |
| A-10 Notifications | templates (en/si/ta), alert health, delivery queue, dead letters/replay, campaign targeting (approval) |
| A-11 Revenue | plans & versions, entitlements, credits, invoices, payments, refunds (maker-checker), reconciliation |
| A-12 Advertising | advertiser CRM, proposals, rate cards, inventory calendar, creative review, campaign approval, reports |
| A-13 Content & brand | home builder, announcements, theme versions, media, preview by role/device/language |
| A-14 Legal & privacy | policy versions, consent records, privacy requests, retention holds |
| A-15 Staff & permissions | staff accounts, roles, MFA status, access reviews |
| A-16 System | feature flags, release control, min app version, maintenance, health, queues, backups, audit log, approvals inbox |

## 6. Service catalogue seeds — CAT-01
File: `seeds/service_categories_v1.csv` — **11 families, 224 leaf categories** extracted from V4 §02 (A–J) plus family K (facility services proposed in V4 §02 J). Columns: stable `code` (e.g. `B.03` = Roof repair and leak rectification), parent, English canonical title, empty `title_si`/`title_ta` (to be filled only by fluent reviewers), source alignment, workflow, form template, role eligibility, verification level, alert tags, proposed pilot enablement, family requirements note.

Rules: codes never change or get reused; import is idempotent (same file hash = no-op); disabling a category blocks new actions only; duplicates merged via aliases (CAT-06). Real Engineering's six families are labelled "source-aligned"; all others are proposed marketplace coverage, not claims about any company.

Pilot proposal (OD-05): families A–F enabled; G–K seeded but disabled until their modules pass gates.

## 7. Localization plan — LOC-01/02, TR5-01…05
1. **Locales:** `en`, `si`, `ta`. Language selectable before registration and anytime; stored per user and separately for guests (device).
2. **Static UI:** Flutter ARB files (`app_en.arb`, `app_si.arb`, `app_ta.arb`) with ICU plurals; Laravel `lang/{en,si,ta}`; keys like `job.publish.button`. CI fails on missing keys in any locale for **critical** namespaces (auth, legal, safety, payment, errors) and on raw keys rendered.
3. **Server-managed text:** categories, form labels, notifications, help, legal → versioned `locale_resources`; publish only reviewed versions; admin preview per locale.
4. **Fonts:** Noto Sans + Noto Sans Sinhala + Noto Sans Tamil, bundled (no runtime download). Test long strings at 360/390 dp widths and 200 % text scale.
5. **Formatting:** LKR `Rs. 150,000.00` style decided with reviewers; dates in Asia/Colombo; numbers/units are structured values formatted per locale and **never machine-translated** (TR5-04).
6. **User content:** original text + source locale always stored and shown on request; machine translation asynchronously via adapter (null provider until OD-07); labelled "Machine translated · View original · Report translation"; edits invalidate translations.
7. **Search:** Unicode normalisation (NFC), Sinhala/Tamil aliases and common transliterations (e.g. "welding" / "වෑල්ඩින්" / "weldin") in a reviewed alias dictionary; tested with real queries from native speakers.
8. **Glossary:** `seeds/glossary_core_en_si_ta_DRAFT.csv` — 39 core terms with **draft** Sinhala/Tamil suggestions to speed up reviewers. They are explicitly unreviewed; two terms are left for the translator. Nothing from it is published until a fluent reviewer approves it.
9. **Review workflow:** translator → reviewer (different person) → publish; legal/safety/payment strings additionally reviewed by counsel.
10. **Acceptance (TR5 / T-LOC):** three complete journeys per language on device; `15 x 20 ft` and `LKR 150,000` preserved across languages; outage shows original; malicious text inert; glossary correction + rollback works; native-speaker sign-off recorded.
