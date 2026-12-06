# IRONWORKS.LK — Final Developer & Launch Baseline V5.0 (text copy)
> Text extracted from the owner-supplied PDF `IRONWORKS_Final_Developer_Launch_v5_1.pdf` (71 pages) on 2026-12-06 so it can be versioned and searched. Page markers keep the original pagination. If wording here and the PDF differ, the PDF is the reference copy. Changes and decisions made after this baseline are recorded in `docs/IMPLEMENTATION_ADDENDUM.md`, which takes precedence.

---
<!-- page 1 -->

IRONWORKS.LK | Final Developer &
Launch Baseline V5.0
06 December 2026 | Algorithm Think Digital | Confidential | Proposed final requirements baseline

01 | Authority and product promise

V5 adds the following mandatory requirements to the retained V4 handbook, V3 specification and V2
mobile/backend SRS appendices. In conflicts, explicit V5 rules prevail, then V4, V3 and V2. All other
requirements survive. This is one integrated requirements and launch reference, not a finished application or
final executable technical contract. Product promise: one trustworthy, easy-to-use Sri Lankan marketplace for
ironwork, steel, construction, jobs, labour, materials, machinery and industrial spaces. People seeking work and
people seeking someone to do work are equally important. No competitor branding or proprietary designs shall
be copied. All proposed categories are marketplace possibilities, not assertions of Real Engineering's
capabilities. No preferential verification or hidden ranking for affiliated businesses.

02 | Four user-facing surfaces, one backend

SUR-01 Public website at ironworks.lk: responsive multilingual home, category/district browse, approved
service/provider/property/product/job listings, search, details, sign-up/sign-in, help, pricing, advertise enquiry,
safety guidance, policy pages, account deletion request and app download links when actually available. Public
pages use server-rendered Laravel templates, canonical/hreflang links, sitemap, accessible metadata and
cache; authenticated or private pages and staging are excluded from indexing. Public website must never reveal
exact private job addresses, CVs, NIC or personal phone numbers without appropriate authorization. Expired
listings removed from active results, with safe status pages. No fabricated SEO reviews or structured data.

SUR-02 Flutter Android/iOS app: customer, provider, worker, property owner, supplier and rental modes on one
account. Guest discovery, guided post, location-based search, saved items, activities, messages, notification
centre and privacy settings. Same backend permissions regardless of device. Public links deep-link to app when
installed and fall back to web; every deep link rechecks authorization.

SUR-03 Admin web system at admin.ironworks.lk: separate staff authentication, MFA, role permissions,
configuration, verification, moderation, reports, advertisements, billing, legal, support, translations, system
health and audit. Staff access to personal data is case-bound. Admin may not impersonate users silently, edit
accepted commercial terms, forge verification or reset financial history.

SUR-04 Authenticated provider/business web workspace (proposed portal at portal.ironworks.lk): profile,
listings, jobs, bids, project history, property, inventory, applications, staff, subscriptions, ads and reports
according to activated roles. Share the Laravel backend, components and policies; avoid maintaining separate
business logic. Customers can manage their own activities in authenticated web views. R1 delivers core web
workspace; expanded workflows follow module release. Never reuse staff admin privileges for providers.

SUR-05 API at api.ironworks.lk; protected staging with separate keys/database/storage. All clients call the same
domain services and permission policies. Laravel/PHP, Flutter and PostgreSQL remain proposed stack; pin
compatible supported versions during WP-00. Node.js is not needed as a production runtime for this
architecture; build tooling may use it locally. No dedicated IP purchase solely for Node.js. Hosting preflight and
migration gates in V2/V4 remain binding.


1

---
<!-- page 2 -->

Acceptance: create one job in mobile, find approved public projection in web, submit quotation in portal, view
permitted admin case, accept on mobile; all clients see the same authorized state. Direct URL access cannot
expose another account's records. Test cache invalidation, language switching and expired listing removal.

03 | Simple and inclusive user experience

UX5-01 Home offers two prominent journeys: Find work / Find someone to do my work; additional shortcuts Find
materials, Rent equipment, Find warehouse. Guest can browse without registration; ask for account only before
contact, posting, applying or contracting. Choose language before registration; remember preference
independently of location. Do not require GPS to use the app.

UX5-02 Use a consistent bottom navigation (Home, Search, Post, Activity, Messages); role switch and
notifications readily visible. Guided forms show common fields first and optional advanced details progressively.
Save draft and restore on network failure; show review screen, price basis, privacy preview and publish status.
Use local phone formats, LKR, familiar district/town names, clear icons with text and plain language. Avoid dark
patterns, forced subscriptions, misleading countdowns and unnecessary permissions.

UX5-03 Search supports service synonyms, Sinhala/Tamil/English and common transliterated terms (reviewed
alias dictionary), district, radius, availability, price basis, rating and verification scope. Result list is always
available alongside optional map. Clear filters, no results suggestions, saved searches, manual location and
low-data mode. Do not imply approximate distance is driving distance.

UX5-04 Support accessibility: scalable text, screen reader semantics, keyboard access on web, contrast, touch
target sizes, no color-only statuses, long Sinhala/Tamil text and small-screen layout. Provide retry, offline and
understandable validation errors in all three languages. Test with actual tradespeople and customers with limited
digital literacy before pilot; proposed target 8 of 10 participants complete browsing, posting or applying without
assistance, record observed failures and improve before launch.

04 | Automatic translation and factual integrity

TR5-01 Locale identifiers en, si, ta; all interface keys, category labels, form labels, help, notification templates
and legal documents stored as versioned localized resources. Bundle reviewed core UI strings; admin can
publish reviewed supported text. Use consistent industry glossary and native-speaker review. No raw keys or
silent fallback for critical terms. Show language selection anytime.

TR5-02 Automatically translate eligible public user-generated listing titles/descriptions and provider bios into
other supported languages through a server-side adapter after submission/moderation. Preserve original text,
source locale, source hash/version, target locale, engine/version, timestamp and review status.
Machine-translated text labelled with View original and Report translation options. Edits invalidate prior
translations. Queue translations asynchronously, cache by content hash and language, deduplicate retries, cap
quotas and monitor spend. Original remains available if provider fails; display translation pending/unavailable.
Never block core transaction on external translation outage.

TR5-03 Chat translation is optional on demand with clear disclosure and privacy review; never send
attachments or entire conversation history to translation provider by default. Exclude OTPs, passwords, tokens,
NIC, BR evidence, private CVs, exact private addresses, confidential quote documents, legal evidence and
sensitive finance fields. Redact/minimize eligible content; confirm processor terms, retention, training use,
transfer and legal basis before enabling external processing. No production personal data in AI coding prompts
or test fixtures.


2

---
<!-- page 3 -->

TR5-04 Prices, dates, quantities, units, grade, SKU, phone, dimensions and agreement IDs remain structured
canonical values and are formatted, not machine-translated. Preserve numerical meaning; no AI-generated
engineering specs, safety advice, certifications, prices, job availability or missing facts. Treat user descriptions
and translation output as untrusted text, escape rendering and do not execute instructions embedded in them.
Agreements, safety/legal texts, refund terms and binding quotation scope require reviewed translation and
explicit agreement on authoritative version; do not silently alter accepted versions. Machine translation alone is
not an enforceable agreement.

TR5-05 Admin translation queue: pending/translated/reviewed/rejected/outdated/failed; glossary, correction,
version comparison, retry, publish/rollback, quota controls and audit. Provider adapter replaceable; no keys in
app. API returns original and permitted translated text with provenance, locale and revision. Data entities
translation_jobs, content_translations, glossary_terms, locale_resources and review_events; unique content
revision/locale, scoped access and retention with source deletion.
Acceptance: mixed-language job with 15 x 20 ft and LKR 150,000 preserves exact values across languages;
changed source invalidates translation; outage uses original; restricted file never leaves storage; malicious text
is inert; reviewer corrects glossary and rollback works; native speakers approve core flows in all languages.

05 | Trust, accuracy and privacy by design

TRUST5-01 Every meaningful factual claim has provenance: user-declared, document-checked, independently
reviewed where supported, or platform-generated from recorded activity. Show verification scope and last
checked date, not blanket 'trusted' or guaranteed safety. Verify business authority and professional qualifications
where relevant. Paid badge and sponsored placement distinct from verification; no purchase of trust. Recheck
expiry and material changes; appeal and corrections supported.

TRUST5-02 Listings require owner attestation, price basis, availability, location accuracy, source photos rights
and current information. Show last updated; periodic reconfirmation and expiry; duplicate/fraud checks with
human review. Report inaccurate price, misleading photo, impersonation, unsafe work or stale availability. Notify
affected parties of material changes. No fake listings, fake reviews, fake seed accounts in production or
guaranteed workmanship claims. Real Engineering can register like any provider under same rules.

TRUST5-03 Minimize personal information. Public profile uses chosen display name, service area, verified
scope and consented contact; no raw identity evidence, home address, exact worker location, private CV,
attendance or financial history. Exact job/property site revealed only to authorized participants at agreed stage;
record sharing and revocation. Private contacts masked by default. Block/report controls, consent-aware contact
exchange, no contact harvesting or unsolicited marketing.

TRUST5-04 Staff data viewer requires case/purpose, limited duration, scoped permission and audited reads;
export requires approval and masked fields. Encrypt restricted fields and private media, short-lived signed
downloads, malware quarantine, secure deletion, retention/legal holds and user access/correction/deletion
workflows. No public buckets for private files. Never place private data in analytics, logs, push payloads or public
search. Keep original evidence and correction history with restricted access.

TRUST5-05 Safety: disclose marketplace intermediary role, check relevant provider credentials, avoid implying
insurance or structural certification, support urgent safety/fraud reports and human escalation. Show scam
guidance before sharing money or documents; report/block from every user-facing listing/chat. No platform
custody or deposits until approved; do not promise recovery of money. Complaints, appeals, consumer rights
and moderation SLAs follow retained SRS and local counsel review.
Acceptance: unverified account cannot use restricted badge; suspended listing disappears from search but
active obligations survive; provider A cannot see provider B's evidence; paid advertiser cannot bypass


3

---
<!-- page 4 -->

moderation; exact location absent from guest API, SEO, notification and analytics; correction request creates
history; account deletion removes eligible data and preserves only documented lawful holds.

06 | Work opportunities, hiring and construction service
requests

WORK5-01 Distinguish service/project request (customer wants work done, receives quotations), labour
assignment (temporary team/worker supply), and employment vacancy (employer seeks employee).
Employment is an explicit proposed extension, not an employer-of-record service. Permit verified employers to
publish role, duties, skill, approximate workplace, work type, shift, employment type, pay range/basis or
disclosed negotiable, expiry, requirements, application method and safety expectations. No misleading jobs,
unlawful discrimination, recruitment scams or hidden application fees. Legal review required before enabling
employment module.

WORK5-02 Worker profile: skills, experience, qualifications, languages, availability, preferred districts/radius,
optional portfolio and private CV, work preferences. Allow apply with selected profile data and consented
documents; no public CV or NIC. Withdraw application; employer can shortlist, request interview, reject or offer;
applicant can accept/decline. Status timeline draft/published/paused/closed/expired and
submitted/viewed/shortlisted/interview/offer/accepted/rejected/withdrawn. Employment contracts and payroll
remain outside scope until separately approved. Do not conflate quote awards with employment offers.

WORK5-03 Job matching uses chosen service areas, saved preferences, verified eligibility, skill, availability and
approximate distance; no continuous tracking by default. Background push notifications use opaque activity ID,
general area and localized safe summary. Check permissions on open. Deduplicate, respect quiet hours and
notification frequency; promotional opt-in separate. Ranking explains match factors; no sensitive identity
targeting. Location permission optional; stale/unavailable location falls back to selected town/district. User can
disable alerts without deleting account.

WORK5-04 Admin controls job types, industries, skills, form templates, eligibility, salary units, expiry, alert radius
bounds, campaign slots, fraud rules and moderation. Employment listing fee/subscription only when approved
and disclosed to employers; ordinary jobseekers free at launch. Data: employment_listings, applications,
application_versions, interview_requests, offers, skill_preferences, saved_searches and match_events; scoped
employer actor and applicant, unique active application, audited state transitions. API
/api/v1/employment-listings, /applications, /interviews, /offers, /match-preferences; list/filter and mutations under
policy. R2 proposed employment launch; R1 already supports service requests and provider job matching.
Acceptance: customer posts roofing request and receives quotes; worker finds nearby relevant opportunity
without GPS; applicant chooses what CV data to share; employer cannot access other employer's candidates;
expired job stops alerts; withdraw restricts future access subject to documented retention; payment does not
grant verification.

07 | Admin-controlled growth and monetization

ADM5-01 One control centre manages website and app using shared versioned configuration: localized page
sections, homepage ordering, navigation entries within supported types, catalogues, icons, dynamic forms,
help/FAQ, glossary, notification templates, feature flags, announcement and maintenance windows, allowed
upload types, search synonyms, moderation queues and support contacts. Preview by role, device and
language; draft/review/publish/rollback, scheduled release and audit. Security boundaries, schema changes,
arbitrary code, permissions escalation and secret access cannot be ordinary CMS settings. New workflow,
native capability or incompatible API requires tested release.


4

---
<!-- page 5 -->

ADM5-02 Revenue: provider subscriptions, listing boosts, managed advertising, self-service ads, directory
sponsorship and future approved commissions. Advertiser may submit creative or request ATD-managed
campaign; staff records client authorization, quote, invoice, payment status, placements, start/end,
language/district/category targeting, creative approval and performance report. Clearly distinguish ad
spend/creative service fees from platform subscription and gross marketplace value. Do not promise leads; no
targeting from private records. Review creative and landing links, enforce frequency and budget limits and
refund/cancellation terms. Paid launch conditional on store and merchant approval; digital entitlements and
physical service payments remain separate. Existing ledger, webhook and reconciliation requirements retained.

ADM5-03 Dashboard reports funnel (search -> contact -> quote/application -> accepted -> completed), verified
supply, coverage, retention, notification opt-outs, translation failure/cost, ad impressions/clicks,
subscriptions/churn, net revenue, complaints and unresolved cases. Define each metric, limit data access and
aggregate small cohorts to protect privacy. Finance exports must reconcile to source ledger. Owner decides
prices; all examples in previous versions are illustrative only.

08 | Execution, gates and acceptance evidence

REL5-01 WP-00 must produce a single traceability matrix for every retained and V5 requirement, deduplicate
shared IDs, resolve release dependencies, architecture decision register, screen inventory for all surfaces, data
dictionary/ERD, OpenAPI, permission matrix, threat model, translated glossary, test plan, seed catalogue and
implementation tickets. No silent deletions. Use private company-owned Git, branch protection, secret scanning,
reviewed diffs, pinned dependencies, synthetic fixtures, CI tests, backup/rollback and clear documentation. Solo
developer cannot independently approve own security/finance/legal gate; arrange independent reviewer before
public launch. Claude may assist but never certify its own output.

REL5-02 Proposed release order: R0 architecture/hosting; R1 secure identity, directory, service requests,
quote/project, location alerts, public website, core portal, admin, trilingual UI and eligible listing translation,
messaging, support and trust; R1b industrial property classifieds; R2 property lease, equipment, labour,
materials and approved employment workflows; R3 approved physical payments/commissions and enterprise.
Subscription/ads foundation in R1, live billing only after compliance and tests. All modules remain in scope;
enable only after their own gates. Pilot limited districts with genuine providers and moderated content. No fake
activity for launch.

REL5-03 Before each release verify unit/integration/contract/device tests, authorization negative tests,
concurrency, localization, accessibility, low connectivity, queue retries, translation fallback, privacy leakage,
billing sandbox, restore drill, load targets and monitoring. Independent security review and penetration test; zero
unresolved critical/high security or integrity defects. Stage release, signed Android/iOS builds, store disclosures,
policy links, deletion flow, support contact, reviewer test access, gradual rollout, rollback and incident response.
Legal counsel confirms current Sri Lankan privacy, labour, property, consumer, tax/payment duties; verify
current Apple/Google policies before submission. No guarantee of approval or legal compliance from this
document.

REL5-04 Owner approvals outstanding: legal operator, launch districts, brand, catalogue activation, employer
module/legal terms, privacy processor choices, translation provider and native review, merchant/store contracts,
prices, staffing and independent reviewer. Technical blockers: executable ERD/schema/API, selected versions,
hosting benchmark, signed builds and real QA evidence not yet produced. Existing shared host only for
compatible development/staging/restricted pilot; migrate if gates fail. Define operating budget for SMS, maps,
translation, storage, support and billing. Monitor daily, patch regularly, test restore and permissions quarterly,
review major changes before release.


5

---
<!-- page 6 -->

09 | Claude handoff instruction
Read this V5 extension and all retained V4/V3/V2 requirements in full. Start WP-00 only. Generate CLAUDE.md
and traceability matrix, identify conflicts and decisions, produce architecture, ERD/data dictionary, OpenAPI,
permission matrix, threat model, screen inventory, localization glossary, category seeds, backlog and
hosting/test plan. Include all four client surfaces and new translation, trust and employment requirements. Ask
owner to approve unresolved decisions. Do not implement all modules in one operation. One ticket per branch;
run actual tests and report results, changed files and risks. Never use live credentials or personal data; never
deploy without explicit owner approval. A feature is complete only when acceptance evidence, security,
translations, documentation, migration/rollback and review pass. Treat this handbook as requirements, not
evidence of completed software.


6

---
<!-- page 7 -->

IRONWORKS.LK | Developer & Launch
Handbook V4.0
06 December 2026 • Algorithm Think Digital • Confidential • Proposed implementation baseline

01 | How to use this handbook
This V4 extension and the attached V3 baseline form one master specification. V3 and its original V2 mobile and
backend appendices remain authoritative except where an explicit V4 addition applies. Implement all approved
modules in phases; do not silently drop requirements. This is a requirements and execution handbook, not
completed software, an executable schema, certified security or a guarantee of store approval. The owner
approves the initial catalogue, business rules and legal operator before development. The Real Engineering
company profile identifies six existing service families: Structural Steel Construction, Warehouse Construction,
Civil Construction, Roofing & Cladding, Steel Fabrication & Installation, Design & Planning. Roofing, balcony and
car porch are expressly requested by the product owner. All other detailed categories below are proposed
marketplace coverage, not assertions that Real Engineering currently performs each service. No exclusive lead
routing or preferential verification for any company.

02 | Service catalogue and seed requirements

CAT-01: Seed the following hierarchical categories with immutable IDs, editable localized titles, descriptions,
synonyms, icons, sort order, parent, enabled state, role eligibility, verification level, form template and alert
matching tags. Each semicolon-delimited item is a selectable leaf or group with further leaves. Import from
reviewed CSV/JSON via staging preview, validation, transactional publish and rollback. Do not create duplicate
IDs on repeat import. A service may be linked to multiple search synonyms but has one canonical ID. Initial
English labels below are canonical concepts; Sinhala and Tamil labels must be reviewed by fluent speakers
before public release. No untranslated keys in UI. Each category can be disabled without breaking existing
agreements. Seed all; activate only operationally supported categories.

A. Steel and industrial construction (source-aligned family)
Structural steel buildings; portal frame buildings; industrial sheds; factory and workshop structures; steel
warehouses; logistics and distribution centres; agricultural sheds; commercial steel buildings; steel extensions;
mezzanine floors; steel platforms; walkways and catwalks; steel staircases; industrial canopies; loading bay
shelters; steel trusses; columns and beams; structural strengthening; dismantling and relocation of steel
structures. Require intended use, dimensions, span, height, drawings, loads if known, site and design
responsibility; engineering approval for structural work.

B. Roofing and cladding (source-aligned family)
New roof installation; roof replacement; roof repair and leak rectification; steel roof frames; roof trusses; metal
roofing sheets; insulated sandwich panel roofs; tile roof support and installation; polycarbonate and translucent
roofing; skylights; wall cladding; roof insulation; gutters and downpipes; flashings; ridge caps; roof ventilation;
roof waterproofing; industrial roof maintenance; roof painting. Require roof type, pitch if known, approximate
area, height, access, existing material, leakage, removal/disposal, photos, safety arrangements and warranty
terms.


1

---
<!-- page 8 -->

C. Residential and architectural metalwork (owner-requested expansion)
Balcony construction; balcony railing; balcony enclosure; car porch and carport; vehicle parking canopy; veranda
and patio roofing; pergola; awning; entrance canopy; terrace covers; garden gazebos; gates
(swing/sliding/manual/automatic); boundary fencing; security grilles; window grills; handrails; balustrades; steel
staircases; spiral staircases; decorative metal partitions; steel doors; roller shutters; metal window frames;
outdoor steel furniture; stainless steel railings; aluminium fabrication; glass and aluminium partitions; insect
screens. Require opening or footprint dimensions, material, finish, style, anchorage, access, automation/power
where applicable, photos and safety design review. Balcony and stair guardrails must be referred to qualified
professionals where required; do not auto-certify compliance.

D. Steel fabrication, welding and installation (source-aligned family)
Mild steel fabrication; stainless steel fabrication; aluminium fabrication; custom fabrication; on-site welding;
workshop welding; MIG/TIG/arc welding services; cutting and bending; CNC/plasma/laser cutting; machining and
drilling; sheet metal work; steel tanks and hoppers (specialist); frames and brackets; pipe supports; steel
erection; bolting and connection works; surface preparation; galvanizing; powder coating; industrial painting and
corrosion protection; repair and reinforcement; fabrication drawing services. Require material grade, thickness,
quantity, tolerances, drawings, finish, installation and inspection requirements; specialist qualification for pressure
or hazardous equipment.

E. Civil and general construction (source-aligned family)
Site clearance; excavation; earthworks; backfilling and compaction; foundations and footings; reinforced
concrete; slab and floor works; industrial concrete flooring; masonry and blockwork; retaining walls; boundary
walls; drainage; stormwater systems; road and yard paving; interlocking paving; commercial buildings; residential
extensions; renovations; demolition by qualified contractors; waterproofing; plastering; tiling; painting; ceilings
and partitions; plumbing; electrical installation by competent providers; industrial utility connections; fire
protection by qualified providers. Require site conditions, quantities, drawings, approvals, utility hazards, safety
and scope of supply. No engineering or electrical instructions generated automatically by the marketplace.

F. Design, planning and professional services (source-aligned family)
Architectural design; structural engineering; civil engineering; MEP design; CAD drafting; BIM modelling; quantity
surveying; BOQ preparation; cost estimation; site survey; geotechnical investigation; project planning; project
management; supervision; inspection and condition assessment; as-built drawings; permit coordination; safety
consultancy; energy and ventilation consultancy. Verify credentials where required; show scope and expiry,
never imply platform certification. Deliverable format, revision count, site visit, authority approvals and
professional responsibility must be agreed.

G. Equipment rental and transport (proposed)
Mobile cranes; boom lifts; scissor lifts; forklifts; excavators; backhoes; loaders; compactors; concrete mixers;
concrete pumps; generators; welding machines; compressors; scaffolding; ladders; power tools; cutting
machines; safety equipment; trucks; low-bed transport; material delivery; lifting and rigging services. Apply V2
rental unit availability, handover, deposit and damage workflow; require operator competency, inspection records,
capacity, insurance where required, delivery, fuel and exclusions. No unverified safety claims.

H. Labour and workforce (proposed)
Welders; fabricators; steel erectors; roof installers; masons; carpenters; bar benders; shuttering workers;
painters; plumbers; electricians; machine operators; crane operators; riggers; drivers; general helpers;
supervisors; site engineers; quantity surveyors; draftspeople; safety officers; maintenance technicians; labour
teams. Apply V2 labour assignment, availability, attendance, replacement and overtime requirements; verify role
credentials, protect worker data and obtain authorization. No automatic employer-of-record or payroll service.


2

---
<!-- page 9 -->

I. Hardware, steel and building materials (proposed)
I/H beams; channels; angles; hollow sections; steel plates; sheets; reinforcement bars; wire mesh; roofing
sheets; sandwich panels; fasteners; anchor bolts; welding consumables; cutting discs; paints and coatings;
sealants; gutters; cement; sand; aggregates; blocks; concrete products; timber; aluminium profiles; glass;
plumbing and electrical supplies; PPE; tools and accessories; used equipment (condition disclosure). Catalogue
variants include grade, dimensions, unit, brand, stock, batch where relevant, technical sheet and delivery costs.
Prohibit unlawful or unsafe listings; use V2 inventory and order controls.

J. Industrial property and facilities (owner-requested expansion)
Warehouse rent; warehouse lease; factory rental; workshop rental; industrial yard rental; storage space rental;
distribution space; cold storage (special requirements); shared industrial space; loading and logistics facilities.
Apply V3 WH-01–08; use property-specific forms and availability, not generic service quote alone. Sale,
brokerage fees and other property transaction models need separate approval. Add facility maintenance,
cleaning, pest control, equipment servicing and industrial relocation as proposed service categories.

03 | Dynamic forms, search and quotation contract

CAT-02: Every service form inherits common fields: request type, category ID, title, description, approximate
district/town, private site coordinates/address, contact preferences, budget/range/quote-only, scope (labour
only/material only/both), quantity/unit, preferred dates, inspection option, attachments, eligibility, closing time,
consent and form version. Category template adds typed attributes with localized label, help, validation bounds,
required/optional, allowed units, visibility condition and safe default. No executable scripts, HTML injection, SQL
or arbitrary validation regex from untrusted users. Server validates all fields and enforces size/count; restrict
fields and options to published version. Preserve submitted snapshot and old values when admin edits. Unknown
clients skip optional unsupported components; incompatible required components block submission with
update/support prompt.

CAT-03: Provider capabilities include multiple category IDs, skill levels, documents, service districts/radii,
availability, pricing basis, minimum job, inspection fees, portfolio, response time and service mode
(site/workshop/remote). Search localized synonyms, transliteration where tested, category ancestors, region,
verified scope, availability, price basis and rating. Do not compare hourly and fixed prices as equivalent.
Sponsored items explicitly labelled and must still match category and eligibility. Show organic alternatives.
Search suggestions and popular categories managed through admin, not fabricated results.

CAT-04: Quotation builder supports itemized scope, quantity/unit, rate, materials, labour, transport, inspection,
taxes if applicable, discounts, exclusions, warranty, dates, payment milestones, drawings and revisions.
Calculate using server decimals; accepted version immutable. Compare equivalent cost components and
exclusions; no recommendation solely on cheapest price. Customer can request site visit, clarifications and
revisions. Award atomically; preserve evidence and approvals. Apply V2 job/RFQ/bid/project lifecycle.
Emergency jobs must not promise immediate arrival or emergency response.

CAT-05: Job alert matcher uses category IDs, ancestor rules explicitly enabled, provider capability/verification,
service area, availability and eligibility. Notify only matching opted-in providers, not all users. Deduplicate on
event+actor, cap frequency, quiet hours, retry and log delivery. Exact address available only when authorized.
Test 25 km boundary, location denial, district fallback, blocked providers, duplicate event, expired job and
trilingual notification text.

CAT-06: Catalogue approval and operations: admin drafts, previews all languages/roles, validates templates and
compatibility, publishes version, audits before/after, and rolls back by new version. Merge duplicates using
aliases without changing historical IDs. Deactivation blocks new actions only. Dashboard shows category
demand, eligible supply, no-result searches, response conversion, complaints and revenue; no raw NIC or exact
personal location.


3

---
<!-- page 10 -->

04 | Solo developer implementation work packages
Each ticket records requirement IDs, acceptance tests, scope, migration plan, security risks, dependencies,
screenshots/API evidence and rollback. Use private Git repository with docs/, backend/, mobile/, infrastructure/,
tests/, and .github/workflows/ (proposed monorepo). Keep CLAUDE.md, ADRs, OpenAPI, ERD and translation
resources versioned. Never paste production credentials, real personal data or signing keys into AI tools. Review
generated diff and dependency scripts before execution. Protect main and use required CI; if solo, record
self-review and obtain independent review for auth, financial, privacy and release changes. No auto-deploy by AI.

WP-00 Foundation: read V4/V3 and original appendices; reconcile requirements in traceability register; decide
supported Flutter/Dart, PHP/Laravel, PostgreSQL versions and actual host compatibility; approve legal operator,
brand, release geography, catalogue and budget; produce ADRs, ERD/data dictionary, OpenAPI and threat
model. Exit: owner approves baseline and architecture, tests and unresolved decisions tracked.

WP-01 Local setup: Windows VS Code, Git, Flutter SDK, Android Studio/emulator, PHP/Composer, PostgreSQL
and API client; run flutter doctor, PHP/Composer checks, DB connectivity, emulator smoke test; use dummy
seeds and separate .env.example. iOS needs macOS/Xcode or approved cloud build and real iPhone tests. Exit:
clean clone can install, migrate, seed, test and run with documented commands.

WP-02 Identity and security: authentication, OTP adapter sandbox, refresh rotation, account
actors/memberships, permission matrix, admin MFA, document quarantine/storage, audit and revocation. Exit:
cross-tenant and brute-force tests, revoked session denial, private file denial, no sensitive logs.

WP-03 Configuration/admin: category seed import, versioned forms, translations, home builder, feature flags,
theme, legal consent, staff permissions, reports and approvals. Exit: publish/rollback and disabled-module tests;
mobile fallback works; no arbitrary code or privilege escalation.

WP-04 Core marketplace: provider directory, listings, jobs/direct RFQs, category matching, location alerts,
quotes, inspections, award, projects, chat, review and disputes. Exit: concurrent award and quote immutability,
matching, notification authorization and end-to-end customer/provider UAT.

WP-05 Mobile integration: all shared screens and core journeys, language switching, map/list, saved items,
offline drafts, media uploads, push, accessibility and low-end Android performance. Exit: real-device tests, no
hardcoded text, secure session storage, all failure states. No fake completed screens or placeholder API
responses in production.

WP-06 Property: R1b listing and viewing, R2 agreements/occupancy, handover and renewal. Exit: property
authority check, coarse location, moderation, conflicting occupancy and viewing tests. R1b can ship separately
when approved.

WP-07 Revenue: entitlement engine, plan editor, managed ad CRM/proposals, inventory, sponsored labels,
boosts, reports, invoice and sandbox store/gateway adapters. Exit: duplicate callbacks, expiry/downgrade,
reconciliation and campaign tests; live billing remains off until legal/store/merchant approval.

WP-08 Expansion: equipment, labour, materials, separately gated. Exit: concurrent reservation, worker overlap,
stock integrity, delivery/return and dispute tests. WP-09 production readiness: load/restore, penetration test, legal
policies, store metadata, release signing, support coverage, incident runbooks, staged rollout and monitoring.
Exit: all gates signed. WP-10 continuous operation: patches, support, fraud review, metrics, backups, periodic
access reviews, billing reconciliation, dependency upgrades and feature backlog.


4

---
<!-- page 11 -->

05 | Launch runbook and acceptance gates

LA-01 Local: reproducible setup, CI green, migrations from empty and upgrade snapshot, dummy data only.
Staging: separate API hostname, DB, object store, credentials, SMS sandbox and billing sandbox; protected
access; no real customer data. Existing Exclusive Hosting is conditional on PHP extensions, Composer/SSH,
PostgreSQL, scheduler, queue, TLS, private storage, outbound requests, resource and restore tests.
Node.js/Dedicated IP not needed for proposed Laravel runtime; frontend asset build may use Node locally. If host
fails, migrate to VPS/cloud before pilot. Never claim shared hosting capacity without benchmark.

LA-02 Security release checklist: verify deny-by-default object access for every endpoint, token rotation/reuse,
OTP throttling, MFA, secret scanning, dependencies, TLS origin, upload malware quarantine, sensitive field
encryption and logs, rate limits, anti-enumeration, signed webhook replay, backup recovery and privacy deletion.
Independent penetration test before public launch; zero open critical/high security or data integrity issues; fix
critical functional issues. Retain actual evidence and reviewer sign-off.

LA-03 Store preparation: organization-owned developer accounts and signing/recovery, unique package/bundle
IDs, release icon, screenshots and store listing in supported languages where available, support URL, privacy
policy, account deletion URL, data safety/privacy declarations, permission usage strings, content rating, UGC
report/block/moderation, reviewer test account and review notes. Verify current Google Play and Apple rules at
submission, including account-specific testing requirements, target SDK, billing for digital entitlements and
physical service payments. No claim of approval or fixed current fees. Submit internal/closed tests as applicable,
iOS TestFlight, real devices and staged rollout. Store reject -> record reason, fix, retest and resubmit. Keep
compatible API for previous supported builds; mobile rollback via safe server flags and corrective build, not
assumed instant binary downgrade.

LA-04 Pilot: seed real listings only with permission; verify provider identity, train support and moderation, limited
geography, publish clear service/fees and dispute policies, enable free core features only if tests pass. Measure
matching latency, quote response, job-to-award, repeat use, retention, complaint rate, crash-free sessions, API
latency and operational workload. Avoid fake reviews and fabricated supply. Expand only with owner sign-off.
Paid launch additionally requires actual merchant/store sandbox-to-live review, tax/invoice setup, refund process,
reconciliation and finance reviewer. No escrow or custody.

LA-05 Operations: daily health/queue/error monitoring, encrypted off-site backup and alert on failure, finance
reconciliation and urgent fraud/safety queue; weekly dependency review and support trends; monthly
access/expenses/revenue/churn review; quarterly restoration and permission drill; independent security
reassessment after major changes and periodically. Define named backup operator before public launch.
Incident: isolate feature, revoke tokens/keys, preserve evidence, assess affected data, restore verified backup,
notify according to legal obligations, communicate with users, document root cause and remediation. Do not hide
breach or destroy evidence. Support in all three languages with escalation and fallback.

06 | Claude start instruction and definition of done
Read this handbook, V3 and both V2 appendices in full. Do not generate the entire app at once. Begin WP-00
only: create requirements traceability table (ID, source, module, priority, release, dependency, acceptance test,
status), decision register, architecture, ERD/data dictionary, versioned OpenAPI, permission matrix, threat model,
UI screen inventory, backlog, compatibility checks and test plan. Report conflicts and missing owner decisions;
do not invent approval. Once approved, implement one ticket per branch with tests and migrations, run actual
checks, list changed files and residual risks, and stop for review. Never use production secrets or direct
production deploy. A ticket is done only if acceptance evidence, security tests, translations, error states, docs,
migration/rollback, CI and review are complete. No untested placeholders or claims of production readiness.
Record failed/skipped tests explicitly.


5

---
<!-- page 12 -->

07 | Decisions still required
Owner: approve taxonomy activation, operator/legal entity, ownership/IP, brand, initial districts, staffing, provider
verification rules, pricing and advertising fairness. Technical: finalize versions, schema, API contract, exact host
limits, storage, SMS/maps/push integrations and capacity. Legal/finance: Sri Lankan privacy, property/lease,
labour, consumer, tax, payments, store compliance and contracts. Translation: approved Sinhala/Tamil
terminology and policy texts. Independent security review and production benchmark are future release gates,
not completed work. Sources: original V2 SRS documents dated 04 Dec 2026; V3 master specification dated 06
Dec 2026; Real Engineering Corporate Profile Collage / Company Profile Grid (six service families); owner
requests in current conversation. Detailed catalogue is proposed expansion. Official reference points for later
verification: https://docs.flutter.dev/ ; https://laravel.com/docs ; https://owasp.org/projects/asvs/ ;
https://mas.owasp.org/ ; https://owasp.org/API-Security/ ;
https://developer.apple.com/app-store/review/guidelines/ ;
https://support.google.com/googleplay/android-developer/ . No current legal or store-policy verification is
represented here.


6

---
<!-- page 13 -->

IRONWORKS.LK - Master Product &
Engineering Specification V3.0
06 December 2026 | Algorithm Think Digital | Proposed development baseline | Confidential

01. Authority, scope and reading order
This document extends the Mobile App SRS V2.0 (24 pages) and Admin & Backend SRS V2.0 (25 pages), dated
04 December 2026. All original requirement IDs remain in force unless explicitly changed below. The complete
original texts follow in Appendices A and B. Shared IDs represent one implementation, not two. New IDs in this
document are proposed requirements for owner approval; the latest owner request establishes warehouse
rental/lease, location alerts, three languages, admin-driven configuration and monetization as required scope.
No claim of implemented code, approved legal terms, certified security, final schema, approved store billing or
tested hosting is made.

V3 overrides BR-02/06, ARC-03, FR-ID-03, UX-02/03, API-03, DATA-03 and release sequencing only to add
property listings and matching. Preserve all other baseline requirements. If an ambiguity remains, record an ADR
(architecture decision record) and obtain owner approval before implementation. Standard API prefix is /api/v1
(INT-05 shorthand /v1 is not a separate API). Pilot targets INF-04/05 apply only to restricted pilot; NFR-01/02/04
apply to scaled launch. Never represent pilot targets as achieved.

02. Product, audiences and release strategy

P3-01: One account, multiple personal/business actors and activated roles: customer, steel/civil service provider,
tool rental provider, labour provider, material supplier, PROPERTY_PROVIDER (owner or authorized agent),
advertiser. Staff accounts are separately privileged. Advertiser is a scoped business capability, not blanket staff
access. Property seeker uses customer mode. Company memberships, role switches, verification and account
recovery follow FR-ID.

P3-02: Marketplace navigation: Home, Search, Post, Activity, Messages; profile/notifications in header. Search
has Services, Jobs, Equipment, Labour, Materials, Warehouses/Industrial Property and Businesses tabs.
Provider workspace adapts to enabled roles. All actions have loading/empty/error/offline/permission
denied/success states. Guest browsing of approved public listings is proposed; posting, contacting and
contracting require authenticated eligible users. Save and share public listing links; never share restricted
records or contact documents. Public site provides crawlable approved listings, legal pages, contact/support,
account deletion and store links; private app routes require authentication.

P3-03: Differentiators: location-aware discovery, multilingual guided posting, verified industrial profiles,
structured quotations and commercial history, property availability, and useful provider analytics. No copying
competitor branding or proprietary UI. Business directory includes specialties, service areas, portfolio, optional
authorized contact, ratings and sponsored disclosure. Verification cannot be purchased.

P3-04: Proposed sequencing: R0 foundation and hosting preflight; R1 core jobs, quotes, projects, identity,
admin, chat, location alerts, reviews, directory, property classified listings and inquiries (R1b), subscription/ads
entitlement foundation; R2 property lease workflows and equipment/labour/materials; R3 approved transaction
payments, commissions and enterprise automation. Each module independently gated, not removed. Paid
launch only after billing and legal approval; a free pilot may run earlier. Begin with a limited district cohort, chosen
by owner, then expand.


1

---
<!-- page 14 -->

03. Warehouse and industrial property marketplace

WH-01 [R1b] Owner/authorized agent applies for PROPERTY_PROVIDER, registers personal/business identity
and authority to list. Collect minimum necessary proof of ownership or mandate privately; verification staff record
scope, expiry, evidence, decision and appeal. No public deed, NIC, exact owner home address, or guaranteed
title/structural safety claim.

WH-02 [R1b] Listing purposes RENT and LEASE; configurable warehouse, storage, factory/workshop, industrial
yard and other approved categories. Sale is outside approved scope unless separately approved. Fields: title,
description, district/town, approximate public map point, private exact address, usable floor area and units
(sqft/sqm), land area optional, clear height, access/road width, truck access, loading docks, floor capacity as
owner-declared, electricity/three-phase, water, security, fire/safety facilities, parking, office/toilets, condition,
permitted uses, availability date, photos/floor plans, optional video, accessibility, contact preferences,
owner/agent status. Allow dynamic validated attributes; do not promise regulatory approval.

WH-03 [R1b] Pricing: daily/monthly/yearly/negotiable, LKR rent, deposit, advance, service charges, utility
responsibility, taxes if applicable, minimum lease period, notice and renewal terms, price per area where useful.
Display total known recurring and upfront costs separately and mark unknown costs; no invented fees. Store
money as fixed precision decimals. Moderation states draft/submitted/changes
requested/approved/published/paused/expired/withdrawn/rejected; occupancy available/under
negotiation/held/leased/unavailable is independent. Require periodic availability reconfirmation; automatically
expire stale listings with notice.

WH-04 [R1b] Seekers search map/list by district, town, radius, price/period, area, date, access, power, type,
facilities, verified scope and availability. Allow saved searches, favorites, share, report duplicate/fraud, compare
up to four properties. Public location is approximate by default; exact location only with listing owner's authorized
disclosure or confirmed viewing. Manual search without GPS.

WH-05 [R1b] Inquiry: seeker selects purpose, area, move-in date, duration, budget, intended use and optional
message. Owner can answer, decline or request details. Viewing request proposes date/time, alternative,
confirmation, cancellation, no-show and completion. Prevent double-booked viewing slots where exclusive.
Linked chat and notifications; viewing is not a tenancy commitment. Mark contact disclosure and log consent. No
public personal contact unless explicitly authorized.

WH-06 [R2] Lease negotiation: owner sends versioned offer with premises/unit, dates, rent, deposit, fees,
inclusions, restrictions, notice, maintenance, payment schedule, renewal and conditions. Seeker accepts exact
version; owner confirms. Require legal-approved agreement process and explicit acknowledgement; app record
is not a substitute for required legal formalities. Store original offer and changes immutably. States
inquiry/viewing/negotiating/offer sent/accepted/confirmed/active/ended/cancelled/disputed; decline/expiry
allowed. Exclusive property/unit cannot have overlapping confirmed occupancy; transactional lock or database
exclusion constraint, idempotency key, conflict 409. Record handover checklist, keys, condition photos, utilities,
signed documents, renewal, termination and return evidence. External rent/deposit records are declarations
only; no custody or automatic collection until approved R3 payment capability.

WH-07 [R1b/R2] Admin property operations: moderation, verification, listing quality, duplicate review, reported
scams, availability expiry, disputes, listing performance and fee/boost management. Can pause unsafe content
and request correction; cannot rewrite accepted commercial terms or declare ownership legally valid. Property
reviews only after eligible confirmed activity; no paid verification. Broker/agent rules and lease wording need Sri
Lankan legal review.

WH-08 Acceptance: unauthorized document access denied; approximate location cannot reveal exact
coordinates in API/metadata; stale listing expires; unauthorized actor cannot edit; two concurrent exclusive lease
acceptances produce one winner; version/price changes preserve existing offers; cancelled viewing and expiry
release holds; property search works in all languages; sponsored results labelled; disabled property module


2

---
<!-- page 15 -->

preserves active obligations.

04. Location discovery and notifications

GEO-01: Province/district/town taxonomy with stable IDs, multilingual labels, optional geo boundary dataset with
license and attribution. Provider chooses base locations, districts/radius, skills, active roles, availability and alert
preferences. Customer chooses site district/town manually or optional GPS while using app; no continuous
background tracking in R1. Validate latitude/longitude bounds, accuracy and timestamp; never require GPS for
discovery. Exact site coordinates private; public responses use coarse location. Strip location EXIF from public
media.

GEO-02: On job publication or eligible revision, write outbox event in same transaction. Worker matches
approved active providers with correct role/category, service area, availability and any eligibility constraints;
exclude blocked/suspended actors, closed jobs and opt-outs. Distance via indexed bounding box + exact
distance calculation, or PostGIS if available. District-only matching when coordinates absent. Sort relevance and
distance, not solely paid status. Radius presets 5/10/25/50 km proposed, configurable caps; no silent radius
expansion.

GEO-03: Queue deduplicated alerts by event/actor/channel; per-category/radius settings, quiet hours in local
time, opt-in marketing, digest or instant, configurable daily caps. Essential transactional/security notices
separate. FCM/APNs pushes contain generic job title/district and opaque reference, not exact address or NIC;
deep links recheck actor permissions. In-app notification center is authoritative; retry transient failures with
backoff; dead-letter and operator replay; invalid tokens removed. Do not claim guaranteed instantaneous
delivery. Saved search alerts support warehouses, tools and materials; no paid plan overrides privacy or
consent.

GEO-04: Admin sets taxonomy, category eligibility, radius bounds, quiet-hour defaults, templates in en/si/ta,
throttles, preview/test recipients, alert health and aggregate metrics. Manual campaign targeting requires
permission, consent, approval, audience preview and dedup; prohibit arbitrary exports or individual sensitive
targeting. Test radius boundary, missing GPS, denied location, blocked user, expired job, duplicate event, quiet
hours, opt-out, invalid token, queue outage and unauthorized deep link.

05. Trilingual UX and configurable content

LOC-01: English (en), Sinhala (si), Tamil (ta) at onboarding and settings; persist user preference and allow
independent anonymous browsing locale. Flutter ARB/localization keys for static UI; backend stores localized
title/description/labels/templates/legal versions. Stable machine codes never translated. Use Unicode, Noto
Sans families with Sinhala/Tamil support, locale formatting for LKR, dates, quantities and plural rules. Preserve
user-generated original text; optional machine translation clearly labelled, no disclosure of private content to an
unapproved translator. Search supports normalized Unicode, language-specific aliases and optional
transliteration; test real native queries.

LOC-02: Admin translation workspace tracks missing/reviewed/published translations, glossary, preview,
search, version history and rollback. All required legal text, onboarding, safety, payment and critical error
messages need human-reviewed translations before publishing. Noncritical missing content may fall back to
English with indication; invalid config falls back to bundled safe UI. Static UI changes outside predefined content
require app release. Test long text, wrapping, screen reader, font scaling, keyboard/input, offline mode,
push/SMS/email and consent language.


3

---
<!-- page 16 -->

06. Admin-controlled platform: configuration contracts

CFG3-01: Implement a versioned typed registry for global/role/module/region settings. Each key defines type,
bounds, default, owner permission, sensitivity, schema version, effective dates. Predefined sections: banner,
carousel, category grid, quick actions, featured listings, nearby jobs, saved search, announcement, recent
activity. Admin sets order, label, imagery, audience, dates, supported destination and visibility; preview each
role/language/device. Public config returns only safe published keys, ETag and minimum client version; cache
last-known-good, ignore unsupported types. No scripts, arbitrary HTML, SQL, external executable code or
secrets in remote configuration.

CFG3-02: Dynamic form builder supports text, multiline, integer/decimal, money, units, select/multiselect,
boolean, date/time, file and location. Allow only typed conditional visibility and validation; server validates using
submitted form version. Version stable field IDs; lock historical answers and accepted records; new mandatory
fields affect new submissions only or approved migration. Admin may add service/property categories within
existing workflow templates. A new transactional workflow, native SDK, permission type, new payment provider
or schema change requires reviewed code.

CFG3-03: Admin menu and controls: Overview/KPIs; users/organizations/roles/verification;
categories/forms/locations/translations; jobs/RFQs/bids/projects; property/listings/viewings/leases; equipment;
labour; materials; chat/reports/support/disputes; plans/quotas/credits; advertisers/campaigns/placements;
invoices/payments/refunds/reconciliation; homepage/theme/media; alerts/templates; legal/privacy;
staff/permissions; audit/health/backup; feature flags/release control. List/detail screens filter, paginate, export
scoped and mask restricted data. No raw DB editor. All settings mutations audited. Safe bulk actions require
preview and confirmation; failed rows reported.

CFG3-04: Draft -> validate -> preview -> approve -> schedule/publish -> rollback. Two distinct authorized
approvers for price/finance/refund, policy, privilege and other sensitive changes; no self-approval even for super
admin. Solo development does not remove production maker-checker requirement: designate a second reviewer
or disable affected action until appointed. Emergency security disable may be narrowly delegated with incident
audit and subsequent review. Config flags gate both server actions and client UI; preserve existing activities,
invoices, dispute/support access when disabling. Audit before/after values with sensitive redaction.

CFG3-05: Permission matrix baseline: content editor drafts categories/themes/translations; publisher approves
content; verifier reviews identity and listing authority; moderator handles listings/reviews; support reads only
assigned cases; finance prepares reconciliation/refunds/prices; separate finance approver approves; analyst
sees aggregate metrics only; operator sees redacted health and deploys via CI, not raw personal data; security
admin manages roles with separate approval. Owner recovery break-glass account offline, MFA protected,
monitored; routine admin uses least privilege. API checks action, actor, resource and case context independently
of navigation. Test each role/action including export, cross-tenant, revocation and direct endpoint.

07. Commercial model and advertising operations

REV3-01: Customers use ordinary discovery and posting free at launch. Provider subscriptions can offer larger
portfolio/listing/bid limits, staff seats, analytics, alerts within consent constraints and eligible promotion
allowance. Proposed monthly LKR test ranges retained from V2: individual 1,500-2,500; business 4,500-7,500;
supplier 7,500-15,000. Property provider tiers may use active listing and branch quotas (price TBD). Free tier
remains useful. Version plans, channel SKU, actual price, tax, dates, limits and terms; no retroactive price
changes. Quotas atomic and enforced server-side. No paid trust badge or guaranteed leads.

REV3-02: Ad products: sponsored homepage banner, category sponsorship, district-targeted featured listing,
search boost, business profile promotion, optional lead credit packages. Third-party businesses may contact
IRONWORKS sales even without existing provider subscription. Managed campaign path: staff creates
advertiser/CRM lead, captures authorization, proposal, creative brief, audience, placement/date, agreed pricing,


4

---
<!-- page 17 -->

contract/invoice, payment reference, creative approval, schedule, delivery, report, renewal. Self-serve path:
eligible business selects listing/placement/dates, sees price and disclosure, submits creative, pays through
approved channel, awaits moderation and activation. Never grant campaign solely from client success screen.

REV3-03: Campaign states draft/quoted/awaiting approval/awaiting
payment/approved/scheduled/active/paused/ended/rejected/cancelled/refunded. Separate payment status.
Reserve exclusive inventory transactionally; enforce budget/frequency caps, start/end UTC, audience context
(district/category/role/language), verified click/impression dedup and invalid traffic filters. Track served
impressions, visible impressions where measurable, clicks, CTR, attributed inquiries (explicit attribution window),
spend, net revenue; report definitions and limitations, no guaranteed conversions. Sponsored label on each
surface. No ad on OTP, identity, payment, dispute or safety screens. No sensitive data targeting. Ads use
allowlisted safe URLs/deep links and scanned files, never scripts. Staff can pause immediately; refund/credit
requires approved policy and dual approval.

REV3-04: Ad CRM screens: advertiser account/contact consent, proposals, rate cards, inventory calendar,
creative library, campaign approval queue, invoices, payments, campaign performance, report export, renewal
reminders and support. Self-serve portal includes own campaigns only. Admin configurable fixed-duration ad
pricing initially; CPM/CPC disabled until trustworthy metering and billing approval. Proposed boost LKR
500-2,000 from V2; other prices TBD. Advertising managed via staff does not automatically exempt digital
purchases from platform rules; obtain channel-specific legal/store review before offering purchase links or
external checkout in app.

REV3-05: Digital subscriptions, boosts and credits require applicable Apple/Google store billing review; physical
property rent/material/equipment/service charges use approved physical-commerce routes. Server verifies
receipts and signed webhooks, amount/currency/SKU, transaction ID; retry/idempotency, refund/reversal,
cancellation, restoration and expiry. Store price configuration separate from admin display. Never store card
credentials, never hold deposits or offer wallet/escrow without regulatory and partner approval. Sandbox mode
default, live billing feature flag disabled until sign-off.

REV3-06: Revenue dashboard separates gross platform billings, pass-through marketplace value, tax,
discounts, gateway/store fees, refunds, chargebacks, net revenue, outstanding invoices, settled amounts,
expenses and contribution margin. Monthly recurring revenue, paid conversion, churn, CAC, LTV assumptions,
renewal, ad fill rate, verified leads and complaint rate. Example only: 100 individual x 2,000 + 20 business x
5,000 + 10 property providers x 3,000 (unapproved price) + 10 managed ads x 10,000 (unapproved price) = LKR
430,000 gross/month before fees, tax and expenses. Not forecast. Validate willingness to pay, costs and support
capacity before scaling.

08. Architecture and implementation boundaries

TECH3-01: Proposed Flutter/Dart mobile, Laravel/PHP modular monolith, PostgreSQL, Laravel-rendered admin
(Filament optional after compatibility/security review), REST JSON /api/v1, private object storage, queue/outbox
and scheduler, push/SMS adapters. No Node.js server required by this architecture. Frontend build tooling may
use Node locally, not as runtime. Select supported mutually compatible versions and lock files at R0;
PostgreSQL compatibility and transactional constraints must pass before choosing host. Existing Multi-Exclusive
for development/staging and conditional pilot only; no dedicated Node IP purchase required for proposed PHP
stack, subject to TLS/domain/host validation. Keep api.ironworks.lk stable; separate admin, staging and public
domain. VPS/cloud if resource/security/queue/restore tests fail.

TECH3-02: Repository layout: /backend (Laravel, migrations, tests, domain modules), /mobile (Flutter, ARB files,
tests), /docs (SRS, ADR, ERD, OpenAPI, threat model, permissions, runbooks, test tracker), /infra (deployment
templates, no credentials), /.github/workflows (CI). Use one private company-owned Git repo initially. Separate
local/staging/production data, credentials and signing assets. DB access only by backend. Local Windows
development with Git, VS Code, PHP/Composer, PostgreSQL, Flutter, Android SDK; macOS/Xcode or approved


5

---
<!-- page 18 -->

build service for iOS signed builds and device QA. No real NICs or production credentials in AI prompts, fixtures
or Git.

TECH3-03: API contract conventions: JSON request/response, UTC ISO timestamps, UUID IDs, decimal money
strings and currency LKR, cursor pagination, request correlation ID, stable machine error code and localized
message. All mutations validate actor membership and entitlement; idempotency key bound to
actor+operation+payload, return original result for same payload, conflict for changed payload; rate limits and
structured 401/403/404/409/422/429. Server owns states and totals, never trusts client role or price. Document
schemas, examples, security and response codes in OpenAPI before coding each slice. Mobile backward
compatibility, deprecation window and minimum supported version policies.

TECH3-04: New endpoints (proposed names, exact schemas required at R0/slice design): GET/POST
/properties; GET/PATCH /properties/{id}; POST /properties/{id}/submit; GET /properties/search; POST
/properties/{id}/inquiries; POST /property-inquiries/{id}/viewings; POST /viewings/{id}/confirm|cancel; POST
/property-inquiries/{id}/offers; POST /property-offers/{id}/accept; POST /leases/{id}/confirm|handover|renew|end;
GET/POST /saved-searches; GET/PATCH /me/alert-preferences; POST/DELETE /devices; GET /notifications;
POST /notifications/{id}/read; GET /config; GET /translations/{locale}; POST
/admin/config-versions/{id}/publish|rollback; /admin/advertisers, /admin/ad-proposals, /admin/campaigns,
/admin/properties/moderation. Admin routes distinct, no generic arbitrary state update. Public serialization
excludes private coordinates and identity files. GET /properties/search must be registered before dynamic ID
route or constrained to UUIDs. All routes are design proposals, not working endpoints.

TECH3-05: Additional entities: properties(id, actor_id, category_id, purpose, status, verification_case_id,
public_area_id, private_location_id, form_version_id); property_units(property_id, area, occupancy_state);
property_listing_versions(property_id, version, price, currency, period, terms, effective_at);
property_inquiries(property_id, seeker_actor_id, purpose, dates, state); property_viewings(inquiry_id, slot_start,
slot_end, state); property_offer_versions(inquiry_id, version, terms_snapshot, expiry, state); leases(unit_id,
accepted_offer_id, start, end, state); lease_events(lease_id, type, actor, time, evidence);
saved_searches(actor_id, module, filters_version, locale); alert_preferences(actor_id, category, radius,
channels, quiet_hours); notification_deliveries(event_id, actor_id, channel, state, unique dedup key);
advertiser_accounts(actor_id, billing_contact); ad_proposals(advertiser_id, version, price, state);
campaign_inventory(placement_id, dates, capacity); translation_versions(key, locale, version, state). Use FK
constraints, uniqueness, indexes, audit and retention from V2. Exact data types, nullability, check constraints
and migrations are implementation artifacts, not implied complete here.

09. Security, privacy and abuse controls

SAFE3-01: Threat model: stolen OTP/session -> throttled expiring one-use OTP, hashed challenge, rotating
refresh tokens and reuse detection, OS secure storage, device/session revocation; cross-tenant access -> deny
by default, resource-level authorization and tests for every endpoint; forged payment -> verified signed webhook,
idempotency and reconciliation; listing fraud -> identity/authority moderation, report and appeal; uploaded
malware -> quarantine, allowlist/MIME/signature/size validation, scanning and authorized expiring download;
location stalking -> coarse public location, exact private fields and minimal retention; config abuse -> typed
registry, dual approval, version rollback and audit. Protect SMS endpoints against enumeration, abuse and
budget exhaustion. No OTP or secret logs.

SAFE3-02: TLS to origin, HSTS after validating HTTPS, secure HttpOnly/SameSite admin cookies and CSRF,
CSP, output encoding, prepared statements, guarded mass assignment, SSRF protections for remote URLs,
encrypted sensitive fields and backup, managed key rotation, least-privilege DB/storage. Private
NIC/BR/deeds/worker files; never place them in public web root. Access requires purpose/actor/case policy,
short-lived authorized signed URL, logs without raw document contents. No client-stored keys or disabled
certificate validation. Admin MFA mandatory, step-up for high-risk actions. Cloudflare optional defense-in-depth,
not replacement for backend controls.


6

---
<!-- page 19 -->

SAFE3-03: Account deletion in app and public web route, identity recheck, deletion status, retention exceptions
and lawful holds; export/correction request, purpose-specific consent, data inventory, vendor agreements and
breach response. Collect only required data. No continuous tracking, no ad targeting using identity docs or
private chats. Legal counsel confirms Sri Lankan privacy/property/labour/payment and consumer requirements
and current commencement dates; no legal certification claimed. Store privacy disclosures, permission
descriptions, age eligibility, UGC report/block/moderation, payment and deletion requirements reviewed before
submission.

SAFE3-04: CI runs tests, static analysis, dependency/license and secret scans; lock dependencies, reject
unknown scripts/packages without review, patch regularly. Separate staging/prod; no production credentials for
AI agents. Independent security specialist verifies OWASP ASVS/MASVS/API security, authentication,
authorization, uploads, billing, config and location privacy before public release. Zero unresolved critical/high
security or integrity findings and critical functional blockers. Incident response: isolate affected feature, revoke
tokens/keys, preserve redacted evidence, assess impact, restore verified backup, notify relevant parties per
legal advice, document remediation. Solo operator needs named backup and reviewer before paid production.

10. Mobile and admin screen inventory additions

UI3-01: Mobile shared screens: splash, language, phone, OTP, terms, actor setup, role activation, verification,
home, search/filter/map/list, saved items, post chooser, notifications/settings, activity, chat/thread,
support/report/block, profile, business switch, members, sessions, privacy/export/delete, update/maintenance.
Core job, bid, project, equipment, labour, materials, billing screens follow V2 UX and domain requirements.
Property: search, filters, map/list, detail, compare, save alert, inquiry form, viewing calendar, owner dashboard,
create/edit listing, preview, verification, moderation status, inquiry inbox, offer versions, lease workspace,
handover/renewal/end, report. Advertiser: plan compare, entitlements, subscription history, promotion selection,
preview, checkout/pending/result, campaign status, report, support. Use distinct verification and sponsored
labels. Define empty/offline/error/permission states for each.

UI3-02: Admin additions: property listing queue and detail, owner authority review, inquiry/viewing/lease
timelines, fraud reports; advertiser CRM, proposal editor, placement calendar, creative review, campaign report;
geo taxonomy editor, map preview, alert templates and delivery queue; translation dashboard; configuration
preview per locale/role; approvals, audit and rollback. Responsive desktop console, keyboard access, masked
data, explicit destructive confirmations. Proposed brand from V2 Midnight Steel #172B3A, Forged Copper
#C56B32, Brushed Steel #B8C5CF, Industrial White #F5F7F9; not final. Approve clickable prototype before UI
implementation, validate contrast and real Sinhala/Tamil text.

11. Solo development with Claude and Git

DEV3-01: Start by creating private company-owned repository with MFA, protected main branch, required CI
checks and no force push; use feature branches feature/<ticket-id>. Add this master document under docs and
create CLAUDE.md with the rules below. Use local dummy data, staging, environment templates and gitignored
secrets. Record decisions and requirements in Git issues. Never share production SSH, payment secrets,
signing keys or customer data with an AI coding agent. Do not allow unsupervised deployment or unrestricted
shell/network permission.

DEV3-02: Work order: (1) R0 architecture/ERD/OpenAPI/permissions/threat model/prototype and host preflight;
(2) repository, CI, migrations, health check, environments; (3) identity, OTP adapters, sessions, actor policies
and admin MFA; (4) admin category/forms/localization/config; (5) provider verification/directory, jobs and geo
alerts; (6) RFQ/bids/award/projects; (7) chat/reviews/disputes; (8) Flutter core screens integrated against tested
API; (9) property listings/inquiries and alerts; (10) ads/entitlements and sandbox billing; (11) pilot QA/review; (12)

R2 workflows; (13) R3 approved payments. Each slice includes migration, backend service/policy, API
contract/tests, UI, translations, audit, error states, docs and acceptance evidence. Do not mark complete if any


7

---
<!-- page 20 -->

item missing.

DEV3-03: Prompt for each task: 'Read docs/IRONWORKS_Master_Spec_v3.md and relevant ADR/OpenAPI.
Implement only [requirement IDs] on a feature branch. Before editing, list assumptions, affected files,
schema/API and security implications, and tests. Do not change unrelated modules or silently replace
architecture. Use existing patterns and pinned dependencies. Add positive, negative authorization,
concurrency/idempotency and locale tests where relevant. Run backend/mobile tests and scans, report actual
commands and results, changed files, migration/rollback, remaining gaps. Never claim tests passed if not run.
No real credentials, no production deploy. Stop at review.'

DEV3-04: Owner routine: inspect diff, review migrations and authorization, execute locally, test both
customer/provider roles and languages, commit small changes, push branch, review CI, merge only passing
work. Deploy staging from tagged artifact, verify smoke tests and restore before production approval. Never use
destructive production migrations, force push or copy generated code blindly. AI context resets: keep ADR, API
schemas, status tracker and known issues in Git. Separate reviewer needed for release gates; hire targeted
specialist for security, payments, iOS signing or infrastructure rather than attempting to waive controls.

12. Test and release evidence matrix
- T-WH: WH-01..08: owner/agent verification, public serializer, saved search, stale expiry, viewing cancellation,
competing lease acceptances and immutable offer. Evidence: API integration tests and role-based UAT.
- T-GEO: GEO-01..04: boundary radius, district fallback, blocked/suspended actor, opted-out/dedup, quiet hours,
offline and push deep links. Evidence: fake clock, queue fixtures, device tests.
- T-LOC: LOC-01..02: three complete language journeys, missing translation fallback, native scripts/search, long
labels, legal consent/version. Evidence: human review and device screenshots.
- T-CFG: CFG3-01..05: unauthorized publish, maker-checker, invalid field/form, stale version, unsupported
widget, rollback, flag preserves obligations. Evidence: policies, contract tests and admin UAT.
- T-REV: REV3-01..06: quota races, store price mismatch, invoice/receipt, signed webhook replay, refund,
exclusive ad inventory, expired campaign, invalid clicks, reconciliation. Evidence: sandbox and finance sign-off.
- T-SAFE: SAFE3-01..04 plus SEC/PRIV: cross-actor data leakage, OTP replay, token reuse, malformed files,
signed URL expiry, location privacy, secret scan, admin MFA and recovery. Evidence: independent penetration
report and remediation.
- T-INF: INF/NFR: PHP/Composer/DB compatibility, cron/queue, outbound services, TLS, backups and actual
restore, load, response time and availability. Pilot target 50 concurrent, 99.5%, RPO 24h/RTO 8h; scaled target
300 concurrent, 50 RPS sustained, 99.9%, RPO 15 min/RTO 4h. Both targets subject to budget/measurement;
no claim achieved.
- T-REL: signed Android/iOS release artifacts, native permission denial, poor network, store review checklist,
account deletion, accessibility, rollback. Require actual test logs, environment, expected/actual, tester, date,
defect, approval. No production release if critical/high security or integrity issues remain.


8

---
<!-- page 21 -->

13. Owner decisions and exclusions
Before R0 sign-off: legal operator/IP ownership; brand; phase order and geography; budget and named
support/reviewer; database/host compatibility; storage/maps/SMS/email/push providers; plan prices and free
quotas; property owner/agent proof, legal lease process and listing rules; ad rate card and attribution;
billing/store/merchant eligibility and tax; retention and consent; supported devices; full physical schema and
exact OpenAPI; screen prototype; test and deployment plan. Owner must explicitly approve new prices, workflow
details and release priorities. No unapproved escrow, lending, insurance, legal adjudication, sale marketplace or
employer-of-record. No guaranteed returns, guaranteed jobs, guaranteed uptime or security. This is a
comprehensive requirements baseline, not tested software or final implementation artifacts.

14. Source and handover notes
Original sources: IRONWORKS_LK_Mobile_App_SRS_v2(1).pdf and
IRONWORKS_LK_Admin_Backend_SRS_v2(1).pdf, 04 December 2026. New requirements above are
proposed elaborations based on owner request 06 December 2026. Source links in appendices retained for later
verification; no fresh legal/store/hosting verification is claimed here. The final repository must include exact
schema migrations, OpenAPI, ADRs, role/action matrix, threat model, prototype, CI logs, test tracker,
deployment/restore runbooks, licenses and owner-controlled credentials list (not secrets). Sign-off: Product
owner / Technical reviewer / Security-QA / Legal-finance, dates TBD.


9

---
<!-- page 22 -->

Appendices A & B
Original V2.0 source documents follow, in full and with their original pagination. Appendix A: Mobile Application
SRS (24 pages). Appendix B: Admin Web System & Backend SRS (25 pages). V3 additions and explicit
precedence are defined in sections 01–14 of this master specification.


10

---
<!-- page 23 -->

PRODUCT ENGINEERING / REQUIREMENTS BASELINE

IRONWORKS.LK
Mobile Application
Software Requirements Specification | Version 2.0

04 December 2026 | Proposed baseline for approval
Prepared for the IRONWORKS.LK product team / Algorithm Think Digital

Purpose and boundaries
Android and iOS application: one account with personal/business identities and customer/provider
modes. Covers core jobs, quotations, projects, rental, labour, materials, messaging, reviews,
complaints, billing UX, privacy and dynamic branding. Admin-only functions belong to the companion
SRS.

Companion document
The Mobile Application SRS and Admin Web System & Backend SRS are complementary. Shared
requirement IDs describe the same backend contract, not duplicated implementations. V2.0
supersedes the earlier Yakadaweda LK naming and initial hosting assumptions.

Release status
Requirements only; no software implementation, approved logo, confirmed hosting benchmark, live
billing, legal certification or final SQL/API contract is implied. R1 core, R2 expanded marketplace and

R3 payments/enterprise are phased delivery priorities.
CONFIDENTIAL / DEVELOPER HANDOVER

IRONWORKS.LK / MOBILE SRS / V2.0

1

---
<!-- page 24 -->

DOCUMENT MAP

Contents
01 Scope, objectives and release boundaries
02 Shared architecture and interfaces
03 Identity, onboarding and permissions
04 Discovery, profiles and customer home
05 Job posting and direct quotations
06 Bids, agreements and projects
07 Equipment rental
08 Labour hiring and workforce operations
09 Hardware and material marketplace
10 Communication and notifications
11 Trust, reviews, complaints and safety
12 Mobile monetization and advertising UX
13 Mobile branding, configuration and legal UX
14 Mobile UX and screen map
15 Security architecture and threat controls
16 Privacy, legal and compliance
17 Non-functional requirements and resilience
18 API contract and integrations
19 Cross-system contract and transactional integrity
20 Quality assurance and acceptance matrix
21 Delivery plan, operations and handover
22 References and release sign-off

IRONWORKS.LK / MOBILE SRS / V2.0

2

---
<!-- page 25 -->

REQUIREMENTS / 01

Scope, objectives and release
boundaries
The product shall operate as one mobile application for Android and iOS with a separate
browser-based operations console.

BR-01 Customers can discover verified steel services, publish jobs, compare quotations, hire providers
and manage completion.

BR-02 The same platform supports equipment rental, labour supply and hardware/material
procurement; each module can be enabled independently.

BR-03 Generate recurring revenue through subscriptions, sponsored placements, advertising and
optional lead credits; transaction commissions are conditional on approved payment infrastructure.

BR-04 One login can manage personal and business identities and multiple roles; no separate account
per marketplace module.

BR-05 Sri Lanka first: LKR, +94 phone numbers, province/district/town, English/Sinhala/Tamil,
Asia/Colombo display time; UTC storage.

BR-06 R1 = core jobs, direct quotations, projects, trust, admin and revenue-ready billing/ads. R2 =
rentals, labour and materials. R3 = regulated payments, enterprise and advanced automation. All are
in product scope; stages are delivery order, not deletions.

BR-07 Out of scope until separately approved: platform-held funds, lending, insurance sales, payroll
employer-of-record, guaranteed workmanship and automated legal dispute judgments.

BR-08 Measure verified providers, job-to-bid conversion, completed activities, repeat usage, paying
providers, net revenue and complaint rates.

Acceptance / release evidence
Owner signs scope and priorities; every module has an accountable product owner and release gate.

IRONWORKS.LK / MOBILE SRS / V2.0

3

---
<!-- page 26 -->

REQUIREMENTS / 02

Shared architecture and interfaces
Both documents use a single backend. The mobile client is not a database client; all permissions and
financial rules are enforced on the server.

ARC-01 Flutter Android/iOS and Laravel/PHP REST API + browser admin are proposed. PostgreSQL is
preferred if the host passes compatibility checks; PostGIS and Redis are optional for the initial
deployment, not assumed available. Select one database engine before implementation. Use
supported versions and pinned dependencies.

ARC-02 ironworks.lk public website; api.ironworks.lk stable HTTPS API; admin.ironworks.lk restricted
web console; staging.ironworks.lk protected non-production environment. Separate DBs, secrets,
storage, store and billing sandbox credentials.

ARC-03 Modular monolith: identity, providers, jobs, quotes, projects, rentals, labour, materials, chat,
notifications, trust, revenue, ads, configuration, legal, reporting. Use queues and transactional outbox
for durable background work; use scheduled short batch processing during pilot if persistent workers
are unavailable.

ARC-04 Private S3-compatible media storage and expiring signed links; DB metadata only. Use
database-backed queues/cache where needed; no shared-host WebSocket dependency; use push +
authenticated incremental polling with backoff. Distance filtering may use validated coordinates and
indexed bounding boxes until PostGIS is available.

ARC-05 Company owns Git, domains, signing keys, app store accounts, merchant accounts, hosting
and recovery access. Maintain portable migrations, config templates and documented export/restore.
No source credentials or hardcoded host-specific paths.

Acceptance / release evidence
Deploy a staging environment, test authenticated API and uploads, prove queue processing and
restore; retain migration rehearsal evidence.

IRONWORKS.LK / MOBILE SRS / V2.0

4

---
<!-- page 27 -->

REQUIREMENTS / 03

Identity, onboarding and permissions
Applies to every mobile module. Public browsing is optional; posting, bidding and contracting require
authenticated, eligible users.

FR-ID-01 Choose en/si/ta; normalize mobile number to E.164; send expiring OTP; verify and create or
recover the same account. Limit attempts and resend frequency.

FR-ID-02 Select customer/provider/both, then individual or business. Personal: name, phone, optional
email/photo, address and preferred language. Business: legal/trading name, type, contact, BR where
applicable, branches, website and logo.

FR-ID-03 Activate roles CUSTOMER, SERVICE_PROVIDER, TOOL_RENTAL_PROVIDER,
LABOUR_PROVIDER and MATERIAL_SUPPLIER; switch active actor/role without new login.

FR-ID-04 Business membership supports owner, manager, quotation staff, supervisor and delivery
staff; invitation acceptance, revocation and scoped permissions; prevent removal of last owner without
transfer.

FR-ID-05 Verification states: draft, submitted, under review, more information, approved, rejected,
suspended. Role-specific approval gates bidding/listings; reverify material changes and expired
documents.

FR-ID-06 Private verification: NIC front/back and supporting documents only where justified,
BR/authorization and relevant qualifications. Public profile displays verification scope, never raw
documents.

FR-ID-07 Account settings: sessions, logout, mobile/email change with reauthentication, language,
preferences, blocked users, saved locations, deletion request and recovery.

FR-ID-08 Restrict suspended accounts from new actions but allow necessary existing obligations,
support and appeals; staff access uses separate permission checks.

Acceptance / release evidence
Test duplicate mobile, OTP replay, expired OTP, role switching, revoked business membership,
cross-business access and verification rejection.

IRONWORKS.LK / MOBILE SRS / V2.0

5

---
<!-- page 28 -->

REQUIREMENTS / 04

Discovery, profiles and customer home
All discovery must respect active listing state, visibility, verification and service-area eligibility.

FR-DIS-01 Home displays location, search, categories, quick actions, recent activities, saved items
and configurable banner placements. Ads must be labelled Sponsored.

FR-DIS-02 Search providers by keyword, category/subcategory, district/city, radius,
individual/company, availability, rating, experience and price. Sort by relevance, distance, rating or
price.

FR-DIS-03 Provider card: photo/logo, name, verification scope, main service, general location, rating,
completed count, availability, price basis; view/message/save/request quote.

FR-DIS-04 Provider profile: biography, services, price basis, service zones, portfolio, reviews,
response metrics, verification scope and availability. Exact personal address and private contact
remain protected.

FR-DIS-05 Provider configures primary and up to five additional services (proposed configurable
limit), dynamic skill fields, qualifications, years, team capacity, service radius/districts, portfolio and
working hours.

FR-DIS-06 Availability: available now, selected dates, fully booked, emergency only or unavailable;
support exceptions and holiday schedules. Availability is not a guarantee of acceptance.

FR-DIS-07 Pricing: fixed, starting, hourly, daily, per sqft/kg or quote only; separately display
inspection, transport, minimum charge and inclusions.

FR-DIS-08 Save searches/providers/tools/products; pagination; accessible empty and offline states.
Manual location entry works without GPS permission.

Acceptance / release evidence
Search excludes suspended listings; sponsored ranking is transparent; tests cover location denial,
multilingual strings and category updates.

IRONWORKS.LK / MOBILE SRS / V2.0

6

---
<!-- page 29 -->

REQUIREMENTS / 05

Job posting and direct quotations
Customers can either publish a job to eligible providers or request a quotation directly from a selected
provider.

FR-JOB-01 Job form: type, title, category, description, required skills, dimensions/units,
images/video/BOQ/drawings, location, site contact, budget basis/range, preferred start, completion
deadline and closing date.

FR-JOB-02 Eligibility: approved providers, verified only, company/individual, district or invited only;
configurable max bids, budget visibility and inspection permission. Validate dates, amounts and
required fields server-side.

FR-JOB-03 Draft, publish, edit, pause, extend, cancel, expire, reopen; notify affected bidders of
material changes; accepted scope cannot be silently edited.

FR-JOB-04 Provider job discovery matches category, availability, verification and service zone; card
shows approximate location, budget visibility, urgency, deadline and bid count.

FR-JOB-05 Provider can save/hide/report job, ask private question and request inspection with
proposed time, fee and transport. Customer accepts, rejects or proposes alternative.

FR-JOB-06 Direct RFQ: select service, scope, files, budget, site and deadline; sent/viewed/more
info/inspection/quote received/accepted/rejected/expired/cancelled. Reuse quote version model.

FR-JOB-07 Moderation may hold suspicious jobs; reject with reason and correction route. Never
expose customer exact location to all bidders.

Acceptance / release evidence
Publish a job, match eligible providers, reject ineligible bid, reschedule inspection and complete direct
RFQ through accepted quotation.

IRONWORKS.LK / MOBILE SRS / V2.0

7

---
<!-- page 30 -->

REQUIREMENTS / 06

Bids, agreements and projects
A confirmed agreement is an immutable commercial snapshot; later changes are separate approved
records.

FR-BID-01 Bid types: fixed, estimate, labour only, material+labour, inspection first. Store scope
included/excluded, quantities, unit rates, cost lines, tax/discount, payment schedule, start/duration,
validity and PDF attachments.

FR-BID-02 Calculate total server-side from line items; display LKR and tax/fee breakdown.
Draft/submitted/viewed/shortlisted/revision/revised/accepted/rejected/withdrawn/expired.

FR-BID-03 Customer compares up to four bids, shortlists, messages, requests revision, accepts or
rejects. Revisions are numbered immutable versions; expired or superseded versions cannot be
accepted.

FR-BID-04 Award uses atomic transaction and idempotency key; lock job and accepted version; one
active award per job unless explicitly designed as multi-award. Provider confirms or declines with
reason.

FR-PRJ-01 Workspace shows agreed scope, parties, assigned team, site, milestones, timeline, chat,
files, progress, delays and approved changes. Permissions restrict quote and completion decisions.

FR-PRJ-02 Progress update with timestamp, percent, photos, files and customer action; delay record
includes reason and proposed new date. Change request preserves original contract and proposed
cost/time adjustment.

FR-PRJ-03 Completion submission includes final photos, invoice, warranty, summary and outstanding
amount. Customer confirms, requests correction or opens dispute; corrections retain history.

FR-PRJ-04 Track external payment declarations with receipts and counterparty confirmation; do not
imply platform guarantees or holds funds. Close project and unlock eligible mutual reviews.

Acceptance / release evidence
Concurrent award test produces exactly one winner; revision cannot overwrite accepted terms;
correction and dispute paths retain evidence.

IRONWORKS.LK / MOBILE SRS / V2.0

8

---
<!-- page 31 -->

REQUIREMENTS / 07

Equipment rental
Rental providers manage physical inventory; customers request time-bound reservations with clear
conditions.

FR-REN-01 Activate rental role, verify owner/business, branches, delivery radius, hours and policies.
Add category, brand/model, specs, quantity, condition, images, manuals and operator requirements.

FR-REN-02 Rates hourly/half-day/daily/weekly/monthly/project; deposit rules, fuel, operator, delivery,
collection, late charges and refund conditions disclosed before confirmation.

FR-REN-03 Each physical unit has unique internal ID, private serial, branch, condition and
maintenance history. Calendar supports reservations, maintenance and manual blocks.

FR-REN-04 Customer searches by location/category/date, chooses quantity, delivery/collection,
purpose and site access, submits required private documents and reviews price/deposit summary.

FR-REN-05 Provider accepts, rejects or proposes alternate dates. Atomic reservation prevents
overlapping bookings per unit; expired holds release inventory.

FR-REN-06 Handover records date, unit IDs, condition photos, accessories, fuel/meter and both
acknowledgements. Active rental supports issue reports and extension subject to availability.

FR-REN-07 Return inspection compares handover evidence; late fees/damage claims itemized,
customer can accept or dispute. Never automatically retain entire deposit; external deposit is tracked
only.

FR-REN-08 Complete, review, record maintenance and restore availability only after safety/condition
clearance.

Acceptance / release evidence
Two concurrent requests for one unit cannot both reserve it; return, extension conflict, damage
dispute and maintenance block tested.

IRONWORKS.LK / MOBILE SRS / V2.0

9

---
<!-- page 32 -->

REQUIREMENTS / 08

Labour hiring and workforce
operations
Labour supply is a marketplace module, not automatically an employer or payroll service.

FR-LAB-01 Individual worker, team, agency or company can register; worker records may exist
without own login. Obtain appropriate authorization and protect NIC, contact and documents.

FR-LAB-02 Skills, experience, certificates, work radius, availability, preferred shift, base rate,
overtime, night/weekend, travel, meals and accommodation.

FR-LAB-03 Customer request supports multiple skill categories and quantities, site, dates/hours,
facilities, safety requirements, budget/rate, qualifications, transport and urgent/long-term options.

FR-LAB-04 Providers submit offers identifying verified and available workers, cost and terms.
Customer compares, selects full or partial fulfilment, confirms assignment; prevent overlapping worker
commitments.

FR-LAB-05 Check-in/out using OTP/QR or supervisor confirmation; optional GPS with informed
permission and limited retention; offline entry queues for review, never silently fabricates location.

FR-LAB-06 Attendance states present/late/absent/half day/left early/clarification; both parties review
edits. Overtime separately requested and approved; retain original timestamps.

FR-LAB-07 Worker absence, replacement, removal, extension and safety incident flows; replacements
require eligibility and customer approval where agreed.

FR-LAB-08 Generate daily/weekly/monthly timesheets and final cost from agreed rates, confirmed
time and approved extras. Compliance with labour obligations, employment classification and
workplace safety requires legal review.

Acceptance / release evidence
Test partial fulfilment, worker overlap, disputed attendance, overtime rejection, replacement and
timesheet totals.

IRONWORKS.LK / MOBILE SRS / V2.0

10

---
<!-- page 33 -->

REQUIREMENTS / 09

Hardware and material marketplace
Suppliers publish products and variants, respond to RFQs, maintain inventory and fulfil orders.

FR-MAT-01 Supplier registration and verification; retail/wholesale/bulk/custom, branches, service
zones, delivery capabilities and contact.

FR-MAT-02 Product categories and dynamic attributes; brand, name, unit,
size/thickness/grade/colour, images, technical sheets, variant SKU, minimum order, stock status and
listing moderation.

FR-MAT-03 Fixed, tiered, wholesale, market or quote-only pricing. Stock per branch/stock location;
movement ledger, reservations, expiry, low-stock alerts and adjustment reason.

FR-MAT-04 Search/filter/compare products and suppliers; RFQ supports multiple products, quantities,
specifications, BOQ, required delivery date, site/access and alternative allowance.

FR-MAT-05 Supplier quote versions include availability, variant/spec, quantity, rate,
delivery/loading/unloading, tax, discount, total, validity and alternative. Customer accepts exact
version.

FR-MAT-06 Direct order only for fixed price, confirmed stock and explicit delivery rules. Reserve stock
atomically; prevent overselling and release on expiry/cancellation.

FR-MAT-07 Order states confirmed/reserved/preparing/ready/dispatched/partially
delivered/delivered/completed/cancelled/disputed; delivery line quantities cannot exceed ordered
quantity.

FR-MAT-08 Collection/delivery acknowledgement, proof, wrong/damaged/missing goods,
return/replacement requests, approvals and stock adjustments; preserve commercial history.

Acceptance / release evidence
Test concurrent stock orders, partial delivery, return and quote revision; quantities and totals
reconcile.

IRONWORKS.LK / MOBILE SRS / V2.0

11

---
<!-- page 34 -->

REQUIREMENTS / 10

Communication and notifications
Communication is linked to the actual marketplace activity, with controlled access and an auditable
history.

FR-COM-01 General inquiry per actor pair; linked chat per job, quotation, project, rental, assignment,
order, support or dispute. Prevent duplicate threads and unauthorized participant joins.

FR-COM-02 Text, images, video, documents, voice, location and interactive activity cards; reply, edit
within configurable window, delete for self, report, block, mute, archive and search.

FR-COM-03 Message send/delivered/read/failed states, retry without duplicate, attachment scan and
upload progress. System event messages immutable. Retain dispute evidence under restricted hold.

FR-COM-04 Business shared inbox: assign/transfer, labels, internal notes, permissions and staff
visibility; assigned workers see only their work-related channels.

FR-COM-05 Notification centre: unread, category, priority, deep link, read all; push/email/SMS where
configured; WhatsApp only via authorized integration and consent.

FR-COM-06 Event reminders for bids, verification, deadlines, rentals, attendance, deliveries, disputes,
subscriptions and promotions; deduplicate, rate limit and localize.

FR-COM-07 User preferences, quiet hours and opt-in promotional channels; essential
transactional/security alerts separated from marketing. Deep links recheck authorization.

FR-COM-08 Support tickets with category, related reference, priority, evidence, owner, response and
resolution; support access to messages is case-bound and logged.

Acceptance / release evidence
Verify outsider cannot read conversation; offline send retries once; push deep link cannot bypass
access; marketing opt-out enforced.

IRONWORKS.LK / MOBILE SRS / V2.0

12

---
<!-- page 35 -->

REQUIREMENTS / 11

Trust, reviews, complaints and safety
Platform trust must be earned through genuine transactions, not purchased through subscriptions.

FR-TRU-01 Verified review after eligible completed activity; one review per eligible direction and
activity. 1-5 overall/category ratings, optional feedback and approved media; private report
separately.

FR-TRU-02 Moderate abusive content, privacy leakage, spam, duplicate/fake reviews; preserve
legitimate negative feedback. One official response; limited edit window and audit history.

FR-TRU-03 Complaint from profile, message or activity: category, date, reason, description,
requested outcome and evidence. Priority critical/high/normal; route safety and fraud urgently.

FR-TRU-04 Formal dispute: freeze relevant agreement/evidence snapshot, identify parties, notify,
request response, review timeline, propose resolution and corrective action; retain original evidence
hashes.

FR-TRU-05 Cases:
submitted/assigned/waiting/investigating/proposed/resolved/dismissed/escalated/appealed/closed.
Configurable response SLA and escalation reminders.

FR-TRU-06 Warning, feature restriction, temporary suspension or permanent removal with reason,
expiry and approval. Risk flag is not proof of wrongdoing; human review required for severe penalties.

FR-TRU-07 Appeal to independent authorized reviewer; preserve decision versions. User sees allowed
case evidence, not staff notes or unrelated sensitive data.

FR-TRU-08 Safety report can pause new marketplace actions and hide dangerous listing; direct users
to emergency services for immediate danger. Platform does not guarantee engineering safety or
arbitrate legal rights.

Acceptance / release evidence
Review requires genuine activity; case access is scoped; appeal cannot be decided solely by original
officer; evidence survives deletion request where lawful hold applies.

IRONWORKS.LK / MOBILE SRS / V2.0

13

---
<!-- page 36 -->

REQUIREMENTS / 12

Mobile monetization and advertising
UX
Users must see prices, limitations and sponsored labels before taking action; no purchase is
represented as successful until verified by server.

MOB-R01 Provider plan comparison: show eligible plans, billing interval, actual channel price, quotas,
renewal terms, features and cancellation route. Show free plan, current entitlement, remaining credits
and expiry. Do not sell verification trust.

MOB-R02 Purchase flow: select SKU -> applicable store billing or approved physical-service gateway
-> pending -> server receipt verification -> entitlement activation -> receipt/history. Handle
cancellation, failure, duplicate callbacks and restore purchases.

MOB-R03 Boost flow: choose eligible approved listing, placement/date/duration and price; preview
sponsored disclosure and terms, confirm purchase, show pending/active/ended/rejected and results.
Never promise leads or ranking outcomes.

MOB-R04 Ads: clearly mark Sponsored; direct campaign banners and optional AdMob in prebuilt
placements; consent/settings and frequency limits; no ads on OTP, identity documents, checkout or
dispute/safety screens. Report ad and safe destination routing.

MOB-R05 Physical payments: itemized fee, currency, cancellation/refund terms and selected method;
show pending/confirmed/refunded/disputed status from verified backend. No card data stored in app;
offline payment records are not platform-settled funds.

MOB-R06 Display payments, invoices, subscription and credit history; allow supported
cancellation/refund/support requests. Hide purchase controls when billing integration disabled; keep
historical receipts available.

Acceptance / release evidence
Sandbox test purchase/restore, denied payment, refund, expiry, quota race, ad reporting and disabled
billing.

IRONWORKS.LK / MOBILE SRS / V2.0

14

---
<!-- page 37 -->

REQUIREMENTS / 13

Mobile branding, configuration and
legal UX
Mobile app consumes only supported configuration types from the backend. Admin screens are not
part of the mobile app.

MOB-C01 Load versioned public configuration at startup and refresh on resume with ETag. Cache last
valid theme, localized content and feature flags. Use bundled fallback when config unavailable or
invalid; enforce server permissions even with cached flags.

MOB-C02 Render configured homepage sections, logo, colors, supported fonts, announcements and
banners. Handle unsupported types by skipping safely; validate links and never execute downloaded
code.

MOB-C03 Show versioned Terms, Privacy, customer/provider and module agreements in selected
language. Capture affirmative acceptance where required; separate optional marketing consent and
provide preference withdrawal. Show effective date and accessible policy history.

MOB-C04 Account privacy center: access/correction/deletion request, export status, location
permission controls and notification preferences. Explain retained data/active obligations; allow
account deletion initiation in app and required public web route.

MOB-C05 Force minimum-version update only for necessary compatibility/security; display
maintenance notice and retry. Allow access to support/pending obligations when reasonably possible.
Native icon/name/splash not freely remote-editable.

MOB-C06 Dynamic form renderer supports versioned fields, required/optional labels, local validation
and server validation errors. Preserve drafts; if form changes before submission, explain required
updates without dropping prior answers.

Acceptance / release evidence
Test online/offline theme changes, unsupported section, long Sinhala/Tamil text, policy reacceptance,
deletion and forced update.

IRONWORKS.LK / MOBILE SRS / V2.0

15

---
<!-- page 38 -->

REQUIREMENTS / 14

Mobile UX and screen map
Low-fidelity navigation specification; use the previous mobile wireframes as the visual reference, then
produce a clickable Figma prototype.

UX-01 Shared: splash > language > mobile > OTP > account purpose > personal/business details >
location > terms > home. Profile switcher exposes only activated roles.

UX-02 Customer bottom tabs: Home / Search / Post / Activity / Messages. Profile and notifications
accessible from header. Post routes to job, rental, labour or material request.

UX-03 Service provider: Home / Find Jobs / Bids / Projects / Messages. Rental, labour and supplier
modes replace operational destinations with inventory/requests/assignments/orders as relevant.

UX-04 Core journey: customer home > job form > review > publish > bids > compare > award >
project > completion > review. Provider home > matching job > quote builder > submitted >
accepted > workspace.

UX-05 Form components: labels, helper/error, required flags, OTP, text/number/currency, date,
location, dropdown, checkbox, upload, confirmation. Autosave drafts and recover failed uploads.

UX-06 Cards: provider/job/bid/project/tool/worker/product/order; visible primary action, price basis,
location and status. Status text plus color; sponsored labels distinct from verification.

UX-07 Every critical screen specifies loading, empty, error, offline, restricted, success and
confirmation states. Confirm destructive actions; show next step and reason for denial.

UX-08 Proposed industrial midnight steel and copper design tokens, Noto Sans with Sinhala/Tamil
fonts; validate localization, contrast and tap targets. Brand colors are pending approval.

Acceptance / release evidence
Approve screen inventory and clickable prototype for each role and failure state; design system
components and final screen-level annotations handed over.

IRONWORKS.LK / MOBILE SRS / V2.0

16

---
<!-- page 39 -->

REQUIREMENTS / 15

Security architecture and threat
controls
No application can be guaranteed vulnerability-free. Security is an engineering and operational
acceptance gate. Use OWASP ASVS, MASVS and API security guidance. [2,3]

SEC-01 Authentication: short-lived access tokens, rotating refresh tokens with reuse detection, secure
mobile storage, hashed OTP/passwords, strong admin MFA, session revocation and step-up for
sensitive actions.

SEC-02 Authorization: deny by default, role+resource ownership+actor membership checks, admin
least privilege, scoped exports and staff separation. Test BOLA/IDOR and mass assignment.

SEC-03 TLS everywhere, HSTS for web, CSRF protection for cookie sessions, secure
HttpOnly/SameSite cookies, CSP, output encoding, parameterized SQL, input validation and SSRF-safe
URL handling.

SEC-04 Secrets in managed vault/environment, no keys in repository or app; rotate, separate
environments, encrypt database/backups/private identity fields with controlled key access.

SEC-05 Files: presigned uploads, size/type allowlist, content signature, malware scan/quarantine,
private buckets, expiring authorized downloads, strip image metadata where appropriate; never
execute uploads.

SEC-06 Abuse: rate limits by account/IP/device, OTP throttling, bot controls, suspicious login
monitoring, spam limits, fraud flags with human review; protect against enumeration.

SEC-07 Audit sensitive reads/writes, admin changes, payment events and exports; append-only
restricted logs, tamper detection, alerting, redact secrets and NIC. No raw OTP in logs.

SEC-08 Mobile: no sensitive data in logs/screenshots/cache where feasible, OS secure storage, signed
releases, dependency scans, secure deep links, jailbreak/root signals only as risk inputs; no trust in
client checks.

Acceptance / release evidence
Independent security review and penetration test; remediate critical/high findings before release; test
authorization matrix and recovery of compromised sessions.

IRONWORKS.LK / MOBILE SRS / V2.0

17

---
<!-- page 40 -->

REQUIREMENTS / 16

Privacy, legal and compliance
Privacy by design for Sri Lankan users, workers and businesses. Confirm current commencement dates
and applicable duties with DPA and legal counsel. [1]

PRIV-01 Maintain data inventory and purpose/lawful basis per field; collect minimum data, distinguish
optional vs mandatory, version privacy notice and consent where needed.

PRIV-02 NIC/BR documents, worker records, exact locations, contact and finance data classified
restricted; encrypt, mask and log access. Public profiles show only necessary information.

PRIV-03 User requests: access, correction, deletion, marketing withdrawal and other applicable rights;
verify identity, assign staff, log outcomes and exceptions.

PRIV-04 Retention schedule by data category; automated deletion or anonymization after approved
period; legal/dispute hold with reason, expiry review and restricted access. Backup expiry policy
included.

PRIV-05 Vendor contracts, processor inventory, cross-border hosting review, data breach incident
workflow and notification obligations assessed by counsel. Conduct impact assessment for sensitive
processing and GPS.

PRIV-06 Terms clarify marketplace role, verification limits, provider responsibilities, cancellation, fees,
refunds, complaints, advertising and dispute process. No claims of guaranteed workmanship.

PRIV-07 Review labour supply, occupational safety, product consumer protection, tax/invoicing,
advertising and payment regulation with Sri Lankan legal/accounting advisors before enabling affected
modules.

PRIV-08 App stores: privacy disclosures/data safety, account deletion, UGC
reporting/blocking/moderation, permissions rationale and compliant billing. Recheck policies
immediately before submission. [4,5]

Acceptance / release evidence
Legal/privacy sign-off, vendor agreements, retention policy, deletion workflow and store submission
checklist completed; no claim of legal certification.

IRONWORKS.LK / MOBILE SRS / V2.0

18

---
<!-- page 41 -->

REQUIREMENTS / 17

Non-functional requirements and
resilience
Targets are proposed release acceptance criteria, to be validated against agreed traffic and hosting
budget.

NFR-01 Availability target 99.9% monthly for core API (planned exclusions defined); monitor external
dependencies and display degraded service states.

NFR-02 Initial load baseline: 10,000 registered users, 300 concurrent active sessions, 50
requests/second sustained; revise after capacity study. p95 core read <= 800 ms, write <= 1.5 s
server-side excluding external integrations.

NFR-03 Mobile initial usable screen target <= 3 s on representative mid-range phone and reasonable
4G; compress media, paginate lists, cache safe data and retry on poor networks.

NFR-04 Backup target RPO <= 15 minutes for transactional DB and RTO <= 4 hours; encrypted
point-in-time recovery, daily backups, separate account/location and quarterly restore drill.

NFR-05 Observability: uptime probes, API latency/error, queue lag, DB connections, disk, payment
reconciliation, OTP failure and fraud alerts. On-call escalation and incident runbook.

NFR-06 Accessibility target WCAG 2.2 AA where applicable; 48 dp controls recommended, 44
minimum touch target, scalable text, screen reader labels, contrast, no color-only statuses, localization
expansion.

NFR-07 Compatibility: define supported Android/iOS versions based on actual audience and store
requirements at implementation; test low-memory devices, permissions denial and offline recovery.

NFR-08 Maintainability: module tests, code review, linting, CI/CD, dependency updates, architecture
decisions, API docs, migrations, rollback and backward-compatible mobile API changes.

Acceptance / release evidence
Load report, restore drill, device matrix, accessibility review and monitoring alerts signed off on
staging/production-like environment.

IRONWORKS.LK / MOBILE SRS / V2.0

19

---
<!-- page 42 -->

REQUIREMENTS / 18

API contract and integrations
REST JSON /api/v1 with OpenAPI contract, consistent errors, versioned integrations and server-side
validation.

API-01 Identity: POST /auth/otp/request, /verify, /refresh, /logout; GET /me; POST /actors/{id}/roles;
GET /actors/{id}/permissions.

API-02 Marketplace: GET /categories, /providers; POST /jobs, /direct-rfqs, /jobs/{id}/bids; POST
/bids/{id}/versions; POST /jobs/{id}/award; POST /projects/{id}/changes and /completion.

API-03 Expansion: /tools, /rental-requests, /rentals/{id}/handover; /labour-requests, /offers,
/assignments/{id}/attendance; /products, /rfqs, /orders, /deliveries.

API-04 Shared: /conversations, /messages, /files/upload-intents, /notifications, /reviews, /cases,
/support-tickets; admin endpoints under /admin with separate privilege scopes.

API-05 Revenue: /plans, /subscriptions, /entitlements, /credits, /promotions, /campaigns,
/payment-intents, /invoices; dedicated signed webhook endpoints for billing/gateway.

API-06 Cursor pagination, filtering, stable IDs, request correlation ID, structured field errors; HTTP 401
unauthenticated, 403 forbidden, 409 conflict, 422 validation, 429 rate limit. Never expose stack traces.

API-07 Idempotency key on creation/award/booking/payment; verify actor membership and object
ownership on every request; allowlist writable fields and safe response serializers.

API-08 Integrations: OTP/SMS, email, push (FCM/APNs), maps/geocoding, storage, app billing and
payment gateway; adapter interface, sandbox, timeouts, retries, circuit breakers and health
monitoring.

Acceptance / release evidence
OpenAPI schema, contract tests, webhook fixtures and integration sandbox evidence delivered before
production deployment.

IRONWORKS.LK / MOBILE SRS / V2.0

20

---
<!-- page 43 -->

REQUIREMENTS / 19

Cross-system contract and
transactional integrity
The mobile and admin SRS share these rules; the backend is the sole authority. The physical SQL
schema and OpenAPI schemas are subsequent implementation artifacts.

INT-01 User -> personal actor or organization actor -> actor role; organization membership
determines permission. All API mutations carry active actor context checked against authenticated
user. No cross-tenant reads or writes.

INT-02 Direct quote requests and open jobs use explicit request context and bid version relationships;
award within one transaction with row lock and uniqueness constraint. Exactly one active award per
job; accepted quote snapshot cannot be edited.

INT-03 Use real FK-backed activity registry or explicit typed foreign keys for reviews, disputes,
messages and payment references; never rely solely on unchecked type/id pairs. Review uniqueness
per eligible actor/activity/direction. Version category forms, legal consent and commercial terms.

INT-04 Atomic reservation of rental units/time windows, worker availability and material stock;
lock/check conflict before commit. Decimal money LKR, decimal quantities, UTC timestamps displayed
Asia/Colombo. Idempotent create/award/purchase/reserve endpoints.

INT-05 API domains: /v1/auth, /actors, /providers, /jobs, /quote-requests, /bids, /projects, /rentals,
/labour, /materials, /conversations, /reviews, /support, /billing, /config, /policies, /admin. Use cursor
pagination, request ID, standard field errors and documented 401/403/409/422/429 responses.

INT-06 DB entities for runtime management: config_versions, theme_versions, home_sections,
form_versions, feature_flags, policy_versions, consent_events, plan_versions, subscriptions,
entitlements, credit_ledger, commission_rules, campaigns, ad_events, payment_events, invoices,
refunds, audit_events and outbox. Restrict sensitive values and redact audit payloads.

Acceptance / release evidence
Integration tests prove authorization, idempotency, atomic awards/reservations and immutable
records; reconcile all monetary events.

IRONWORKS.LK / MOBILE SRS / V2.0

21

---
<!-- page 44 -->

REQUIREMENTS / 20

Quality assurance and acceptance
matrix
All requirements above are traceable by ID. QA must retain actual evidence, not merely tick a feature
as implemented.

QA-01 Identity: OTP reuse, duplicate mobile, revoked session, role switch, approval/rejection,
cross-tenant access. Trace FR-ID and SEC-01/02.

QA-02 Jobs: publish/edit/cancel, matching, bid revisions, concurrent award, project change,
completion correction and disputes. Trace FR-JOB/BID/PRJ.

QA-03 Rental/labour/material: concurrent availability/stock conflicts, late return, damage, partial
worker fill, overtime, replacement, partial delivery and returns. Trace FR-REN/LAB/MAT.

QA-04 Communication: unauthorized chat, upload malware, offline retry, read state, notification
preferences, report and block. Trace FR-COM and SEC-05.

QA-05 Monetization: entitlement limits, expiry, renewal, credits, campaign start/end, invalid ad
events, duplicate webhook, failed payment, refund and reconciliation. Trace FR-REV/ADS/PAY.

QA-06 Admin: every role/action, sensitive read/export, CMS version, permission revocation, financial
dual approval and audit. Trace FR-ADM.

QA-07 Non-functional: load, failover/recovery, restore, localization, accessibility, low connectivity,
security scans and independent penetration testing. Trace SEC/NFR/PRIV.

QA-08 Release severity: zero open critical/high security or data-integrity defects; zero blocker/critical
functional defects. Other defects need documented owner acceptance, mitigation and deadline.

Acceptance / release evidence
QA tracker includes requirement ID, test ID, preconditions, input, expected/actual, pass/fail, evidence,
environment, defect and approver.

IRONWORKS.LK / MOBILE SRS / V2.0

22

---
<!-- page 45 -->

REQUIREMENTS / 21

Delivery plan, operations and handover
Stage gates are proposed. Full scope remains planned; do not advertise a module as available before
it passes acceptance.

R0 Discovery/sign-off: confirm legal entity, pricing, brand, target audience, hosting, payment
approach, policies, ERD, OpenAPI and clickable UX. Approve backlog and test plan.

R1 Core production: identity, verification, search, jobs/direct quotes, bids, projects, chat, reviews,
complaints, admin/CMS/ads, configuration, monitoring and revenue-ready entitlements. Paid
boosts/subscriptions only when compliant billing is ready.

R2 Expand rentals, labour and materials independently with operational support,
inventory/attendance integrity, safety checks and dispute handling; pilot before island-wide rollout.

R3 Enable approved physical transaction payments/commissions, enterprise staff tools and advanced
analytics. No custody without approval.

OPS-01 Release pipeline: branch protection, review, automated tests, SAST/SCA/secrets scan, staging
migration, UAT, signed mobile build, canary/gradual rollout, monitoring and rollback.

OPS-02 Runbooks: outage, security incident, lost admin account, payment mismatch, stuck queue,
backup restore, unsafe listing and provider dispute. Assign primary and backup staff.

OPS-03 Handover: source code, build scripts, migration/seed scripts, infrastructure configuration, API
docs, ERD/data dictionary, design files, test results, credential ownership list, licenses and deployment
instructions.

OPS-04 Maintenance: scheduled patches, monthly metrics, quarterly access/restore review, annual or
major-change security review, supported-version policy and backlog change control.

Acceptance / release evidence
Owner can deploy a fresh staging instance, restore backup, revoke vendor access and release an
update without original developer dependency.

IRONWORKS.LK / MOBILE SRS / V2.0

23

---
<!-- page 46 -->

REQUIREMENTS / 22

References and release sign-off
Official guidance reviewed for the current specification; recheck before launch. This is not legal advice
or a hosting guarantee.
Hosting https://www.exclusivehosting.net/hosting/multi-exclusive-plan/ and
https://www.exclusivehosting.net/hosting/compare-plans/
Data protection https://www.dpa.gov.lk/Background and https://dpa.gov.lk/ (PDPA and amendment;
confirm current gazettes and requirements).
Apple https://developer.apple.com/app-store/review/guidelines/ (digital purchase and physical
goods/service distinctions, user content and privacy).
Google https://support.google.com/googleplay/android-developer/answer/9858738 (payments policy).
Digital features normally require applicable store billing unless an exception applies.
Security https://owasp.org/projects/ASVS/ ; https://mas.owasp.org/ ; https://owasp.org/API-Security/
Approval Product owner: __________________ Date: __________
Approval Technical lead: __________________ Date: __________
Approval Security / QA: __________________ Date: __________
Approval Legal / finance: __________________ Date: __________

Acceptance / release evidence
Approve scope, architecture and commercial/legal decisions; track amendments through change
control.

IRONWORKS.LK / MOBILE SRS / V2.0

24

---
<!-- page 47 -->

PRODUCT ENGINEERING / REQUIREMENTS BASELINE

IRONWORKS.LK
Admin Web System & Backend
Software Requirements Specification | Version 2.0

04 December 2026 | Proposed baseline for approval
Prepared for the IRONWORKS.LK product team / Algorithm Think Digital

Purpose and boundaries
Browser-based operations console, shared backend API, database, security, hosting, policy publishing,
configurable brand/homepage/forms, monetization, advertising, billing, reports and long-term
maintenance. Mobile UI is specified separately.

Companion document
The Mobile Application SRS and Admin Web System & Backend SRS are complementary. Shared
requirement IDs describe the same backend contract, not duplicated implementations. V2.0
supersedes the earlier Yakadaweda LK naming and initial hosting assumptions.

Release status
Requirements only; no software implementation, approved logo, confirmed hosting benchmark, live
billing, legal certification or final SQL/API contract is implied. R1 core, R2 expanded marketplace and

R3 payments/enterprise are phased delivery priorities.
CONFIDENTIAL / DEVELOPER HANDOVER

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

1

---
<!-- page 48 -->

DOCUMENT MAP

Contents
01 Scope, objectives and release boundaries
02 Shared architecture and interfaces
03 Hosting, deployment and migration
04 Admin web panel and operations
05 Admin web information architecture and UX
06 Dynamic configuration and homepage builder
07 Brand and appearance management
08 Revenue configuration and entitlement engine
09 Monetization and subscription requirements
10 Advertising and sponsored content
11 Payments, invoicing and financial controls
12 Legal policy register and publishing controls
13 Data model and integrity
14 Entity relationships and state integrity
15 API contract and integrations
16 Cross-system contract and transactional integrity
17 Security architecture and threat controls
18 Privacy, legal and compliance
19 Non-functional requirements and resilience
20 Quality assurance and acceptance matrix
21 Delivery plan, operations and handover
22 Business viability and owner decisions
23 References and release sign-off

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

2

---
<!-- page 49 -->

REQUIREMENTS / 01

Scope, objectives and release
boundaries
The product shall operate as one mobile application for Android and iOS with a separate
browser-based operations console.

BR-01 Customers can discover verified steel services, publish jobs, compare quotations, hire providers
and manage completion.

BR-02 The same platform supports equipment rental, labour supply and hardware/material
procurement; each module can be enabled independently.

BR-03 Generate recurring revenue through subscriptions, sponsored placements, advertising and
optional lead credits; transaction commissions are conditional on approved payment infrastructure.

BR-04 One login can manage personal and business identities and multiple roles; no separate account
per marketplace module.

BR-05 Sri Lanka first: LKR, +94 phone numbers, province/district/town, English/Sinhala/Tamil,
Asia/Colombo display time; UTC storage.

BR-06 R1 = core jobs, direct quotations, projects, trust, admin and revenue-ready billing/ads. R2 =
rentals, labour and materials. R3 = regulated payments, enterprise and advanced automation. All are
in product scope; stages are delivery order, not deletions.

BR-07 Out of scope until separately approved: platform-held funds, lending, insurance sales, payroll
employer-of-record, guaranteed workmanship and automated legal dispute judgments.

BR-08 Measure verified providers, job-to-bid conversion, completed activities, repeat usage, paying
providers, net revenue and complaint rates.

Acceptance / release evidence
Owner signs scope and priorities; every module has an accountable product owner and release gate.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

3

---
<!-- page 50 -->

REQUIREMENTS / 02

Shared architecture and interfaces
Both documents use a single backend. The mobile client is not a database client; all permissions and
financial rules are enforced on the server.

ARC-01 Flutter Android/iOS and Laravel/PHP REST API + browser admin are proposed. PostgreSQL is
preferred if the host passes compatibility checks; PostGIS and Redis are optional for the initial
deployment, not assumed available. Select one database engine before implementation. Use
supported versions and pinned dependencies.

ARC-02 ironworks.lk public website; api.ironworks.lk stable HTTPS API; admin.ironworks.lk restricted
web console; staging.ironworks.lk protected non-production environment. Separate DBs, secrets,
storage, store and billing sandbox credentials.

ARC-03 Modular monolith: identity, providers, jobs, quotes, projects, rentals, labour, materials, chat,
notifications, trust, revenue, ads, configuration, legal, reporting. Use queues and transactional outbox
for durable background work; use scheduled short batch processing during pilot if persistent workers
are unavailable.

ARC-04 Private S3-compatible media storage and expiring signed links; DB metadata only. Use
database-backed queues/cache where needed; no shared-host WebSocket dependency; use push +
authenticated incremental polling with backoff. Distance filtering may use validated coordinates and
indexed bounding boxes until PostGIS is available.

ARC-05 Company owns Git, domains, signing keys, app store accounts, merchant accounts, hosting
and recovery access. Maintain portable migrations, config templates and documented export/restore.
No source credentials or hardcoded host-specific paths.

Acceptance / release evidence
Deploy a staging environment, test authenticated API and uploads, prove queue processing and
restore; retain migration rehearsal evidence.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

4

---
<!-- page 51 -->

REQUIREMENTS / 03

Hosting, deployment and migration
Initial hosting decision: Exclusive Hosting Multi-Exclusive shared plan for development, staging and a
restricted pilot only if acceptance tests pass. Move to VPS/cloud when limits or reliability require it.

INF-01 Official plan page lists PostgreSQL, 16 MB Redis, one Supervisor and optional SSH. These are
advertised features, not guaranteed capacity for this app. Confirm DB version/storage/connections,
PostGIS, PHP extensions/Composer, CLI/SSH, cron frequency, process duration, CPU/RAM/I/O/inodes,
egress, backups, TLS and support terms in writing.

INF-02 Preflight: run Laravel requirements, migration on empty DB, transaction/locking tests, queue
retry, scheduler overlap guard, outbound SMS/email/push/webhook, signed URLs, TLS renewal, upload
size and restore tests. If no compatible database or worker/scheduler, move environment before
deploying affected features.

INF-03 Deploy with public document root only; deny .env, .git, backup and storage exposure. Disable
debug, use production keys, least-privilege DB, secret rotation and restricted staging. No production
personal data in staging.

INF-04 Pilot targets proposed: 50 concurrent active users, p95 read API under 800 ms and write under
1.5 s excluding external services; 99.5% monthly availability, error rate under 1% at agreed test load.
Monitor DB connections, CPU/IO, queue age, storage and 5xx. These are acceptance targets, not
hosting promises.

INF-05 Daily encrypted off-site DB + object backup; proposed RPO 24h, RTO 8h for pilot, tighter after
paid launch. Test restoration quarterly. Paid launch requires approved financial reconciliation and
recovery objectives.

INF-06 Migrate via rehearsed schema/data export and import, media inventory/checksums,
background queue drain, short maintenance window, DNS cutover, rollback plan, reconciliation and
smoke tests. Keep stable API domain to avoid app redeployment. Use VPS before pilot if host cannot
meet security, backup or performance gates.

Acceptance / release evidence
Technical lead signs hosting preflight, load test, backup restoration and migration runbook. Do not
treat a purchased plan as a production readiness certificate.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

5

---
<!-- page 52 -->

REQUIREMENTS / 04

Admin web panel and operations
Separate authenticated web console; permission checks apply to every API action and export, not just
navigation.

FR-ADM-01 Dashboard: active users, verification queue, jobs/bids/projects, rentals, labour, orders,
revenue, ads, support and critical alerts; date and district filters.

FR-ADM-02 Global search with masked sensitive fields; manage account/actor/role, verification cases,
documents, expiry, membership and restrictions; reason required for sensitive changes.

FR-ADM-03 Moderate jobs, listings, portfolios, products, tools, reviews and reported messages. Admin
cannot silently alter user-approved commercial records.

FR-ADM-04 Operations views for bids, projects, rentals/inventory, labour attendance, stock/orders,
deliveries and disputes; evidence viewer, staff assignment, internal notes and SLA queue.

FR-ADM-05 CMS: categories/subcategories, dynamic fields, translations, provinces/districts/cities,
FAQs, legal pages, app banners, promotional campaigns, announcements and versioned publication.

FR-ADM-06 Role permissions: super admin, verification, support, moderation/disputes, content,
finance, analyst, technical operator. Least privilege; separation of duties for finance/refunds/privilege
changes.

FR-ADM-07 Configure plan pricing/limits, commissions, coupons, placement inventory, ad rules,
feature flags, upload limits, moderation thresholds, notification schedules and maintenance mode.

FR-ADM-08 Reports CSV/PDF, export approval for sensitive data, audit logs, staff tasks, health and
backup status. No arbitrary SQL or unreviewed production data editing.

Acceptance / release evidence
Test all role permissions, masked exports, draft/publish content, config versioning, staff revocation and
audit coverage.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

6

---
<!-- page 53 -->

REQUIREMENTS / 05

Admin web information architecture
and UX
Desktop-first responsive browser console with permission-aware menu, searchable records, clear audit
history and safe workflows.

ADM-UI01 Dashboard: users, active providers, verification queue, jobs with bids, awarded/completed
activities, complaints SLA, gross/net revenue, pending reconciliation, ad campaigns, queue/backup
health. Filter date, region and module; metric definitions and last update.

ADM-UI02 Navigation: Overview; Users & Verification; Services/Jobs/Bids/Projects; Rentals; Labour;
Materials; Messages/Support/Disputes; Revenue & Billing; Advertising; Brand & Homepage; Categories
& Forms; Legal & Privacy; Reports; Staff & Permissions; System Health & Audit.

ADM-UI03 List screens: search, filter, sort, paginate, permission-scoped export, saved filters and bulk
actions only where safe. Detail screens: summary, related records, activity timeline, permitted actions,
reasons, history and evidence.

ADM-UI04 Editors: typed fields, localized copy, preview, validation, draft/publish, version comparison,
approval queue and rollback. Financial and legal changes require different authorized reviewer;
prevent self-approval.

ADM-UI05 Dashboard and reports never expose raw NIC or private chats. Sensitive document viewers
require purpose, permission, expiring access and audit. Mask contact details by default.

ADM-UI06 Loading, empty, restricted, validation, error, session expired and confirmation states.
Keyboard access and accessible tables. No privileged action triggered by unsafe GET links.

Acceptance / release evidence
UAT by each staff role; verify unauthorized navigation and direct API calls fail, changes audited and
exported fields masked.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

7

---
<!-- page 54 -->

REQUIREMENTS / 06

Dynamic configuration and homepage
builder
Business staff can manage supported content and rules without developer intervention; new software
capabilities still require tested code.

CFG-01 Typed settings registry: key, type, allowed values/range, scope, default, sensitivity, version,
effective time, editor and approver. Reject unknown settings; no raw SQL, PHP, scripts or unrestricted
HTML.

CFG-02 Manage categories, translations, location taxonomy, allowed role types and verification
requirements. Dynamic fields support text, number, select, multi-select, date, file and location; rules
define required/optional, validation, visibility and role/category applicability.

CFG-03 Version forms and options; preserve existing submitted answers and label snapshots. New
fields never retroactively invalidate completed transactions. Existing records migrate only via
approved migration.

CFG-04 Homepage section builder supports predefined banner, category grid, quick actions, featured
providers/tools/products, announcement and recent activity. Configure ordering, audience, language,
district, date, deep-link destination and frequency. Preview both roles before publishing.

CFG-05 Feature flags per module, role, region, cohort and minimum app version; server validates
access. Disable new activity without hiding existing orders, disputes, refunds or support. Emergency
kill switch requires audit and defined fallback.

CFG-06 Configure maintenance notices, minimum supported app versions, support contacts, localized
notifications, limits, business hours, file limits and report schedules. Security boundaries and secrets
are not ordinary editable settings.

CFG-07 Draft, diff, validation, maker-checker approval for sensitive changes, scheduled publish,
immutable versions, rollback and audit. Cache invalidation and client compatibility checks; keep
historical prices and accepted agreements unchanged.

Acceptance / release evidence
Nontechnical admin adds category/form field, rearranges home, schedules feature flag and rolls back
configuration without code or store release.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

8

---
<!-- page 55 -->

REQUIREMENTS / 07

Brand and appearance management
The product name is IRONWORKS.LK. Proposed premium industrial palette: Midnight Steel #172B3A,
Forged Copper #C56B32, Brushed Steel #B8C5CF, Industrial White #F5F7F9. Final logo and palette
require owner approval.

BRAND-01 Admin can upload separate light/dark internal logos, website/admin logos, email/invoice
branding, tagline, supported font choices and color tokens for backgrounds, primary/secondary/accent,
text, borders and controls. Native app icon, installed name and launch assets require a supported
native mechanism or new store build.

BRAND-02 Theme editor previews customer/provider screens, validates file type/size, safe SVG
sanitization or raster conversion, valid hex values and contrast (target WCAG AA). Preserve
independent semantic status colors and accessible text; block unreadable combinations.

BRAND-03 Draft -> preview -> reviewer approval -> scheduled/published -> superseded/rollback.
Store immutable theme version, author, approval, effective date and checksums. Rollback creates a
new active version, not history deletion.

BRAND-04 Public config endpoint returns allowlisted typed tokens and supported asset URLs, version,
ETag, schema version and minimum client version. Mobile caches last valid config; on invalid/offline
response use bundled defaults. No arbitrary code, scripts or remote native functionality.

BRAND-05 Maintain bilingual/trilingual copy and image alt text; preview text expansion, dark/light
contrast and screen widths 360/390. Brand changes must not alter signed contracts, historical invoice
branding or verification semantics.

Acceptance / release evidence
Publish a theme, refresh both mobile roles without new binary, test offline fallback and rollback, reject
low contrast and malformed assets.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

9

---
<!-- page 56 -->

REQUIREMENTS / 08

Revenue configuration and entitlement
engine
Keep ordinary customer actions free at launch. Prices are editable commercial proposals, not
guaranteed revenue. Paid functionality remains disabled until relevant billing channel is approved.

REV-C01 Plan builder: name/description by language, eligible role/actor, monthly/annual interval, LKR
price, trial, start/end, bid quota, portfolio/branch/staff limits, feature entitlements, sort order and
availability. Example test ranges: Individual 1,500-2,500; Business 4,500-7,500; Supplier 7,500-15,000
monthly.

REV-C02 Separate versioned plan from active subscription contract; preserve price and terms at
purchase. Schedule price changes and communicate renewal changes. Store SKU mappings by
platform and use provider-authoritative localized prices; admin changes do not automatically change
Apple/Google prices.

REV-C03 Entitlements derived server-side from valid subscription, trial or authorized grant. States:
trial, active, grace, past due, cancelled, expired, refunded. Expiry blocks new premium actions but
preserves records and existing obligations; support restore purchases.

REV-C04 Bid credits use append-only ledger with grant/purchase/consume/reversal/expiry, unique
idempotency key, atomic balance check, configurable free quota and period; no negative balance or
cash conversion. Failed bid submission must not consume credit.

REV-C05 Commission rules: module, effective dates, fixed/percent, tier bounds, minimum/maximum,
tax treatment and payer. Preview fee calculation; snapshot rules per accepted agreement. No
retroactive changes. Coupons: eligibility, dates, use caps, stacking and abuse checks.

REV-C06 Finance dashboard: gross billings, platform net revenue, transaction value separately, taxes,
store/gateway fees, refunds, chargebacks, accrued/settled status, manually entered operating
expenses with evidence, export and reconciliation. Do not count entire marketplace value as revenue.

REV-C07 Maker-checker approval for pricing/commission/refund changes, audit and test simulation.
No manual editing of ledger entries; use reversal adjustments. No payment collection until sandbox
tests, merchant eligibility and legal approval pass.

Acceptance / release evidence
Test price version, failed/duplicate webhook, expired plan, concurrent credit use, refund/reversal, store
SKU mismatch and reconciliation.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

10

---
<!-- page 57 -->

REQUIREMENTS / 09

Monetization and subscription
requirements
Commercial numbers below are proposed test prices, not confirmed market demand or guaranteed
profit.

FR-REV-01 Customers free for ordinary discovery and job posting. Free providers retain useful basic
profile and fair bid allowance; paid benefits do not purchase verification or guaranteed jobs.

FR-REV-02 Proposed monthly tiers: Free LKR 0; Individual Pro 1,500-2,500; Business 4,500-7,500;
Supplier Pro 7,500-15,000; Enterprise negotiated. Admin configures effective dates, currency, taxes,
limits and renewal terms.

FR-REV-03 Plan entitlements: bids per period, portfolio cap, branch/staff limit, reports, priority alerts,
eligible promotions. Server enforces limits; accepted activities remain accessible after downgrade.

FR-REV-04 Subscription lifecycle: trial (optional), pending, active, grace, past due, cancelled, expired,
refunded. Renew/cancel/restore; invoice/receipt; show renewal amount and date before purchase.

FR-REV-05 Bid credits optional: grant, buy, reserve, consume and release/refund per policy.
Immutable credit ledger; atomic debit; no fee for failed duplicate submission. Credits are non-cash
entitlements, not transferable wallet funds.

FR-REV-06 Boosts and featured listings: duration, category, district, placement, price and availability.
Proposed LKR 500-2,000 per promotion. Moderation, schedule and sponsored label required.

FR-REV-07 Commission later: configurable fixed/percentage/capped fee per module, fee payer,
effective period and tax handling. Freeze fee snapshot at agreement. No retrospective fee changes.

FR-REV-08 Ad sales, enterprise tools and optional lead packages complement subscriptions. Track
trials, renewals, churn, net revenue, refunds, campaign ROI and support costs.

Acceptance / release evidence
Sandbox tests for purchase, renewal, expiry, downgrade, restore, concurrent credit use and price
versioning; no live billing until policy/gateway approval.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

11

---
<!-- page 58 -->

REQUIREMENTS / 10

Advertising and sponsored content
Admin must sell and manage ad inventory without needing a new mobile app release.

FR-ADS-01 Placement registry: home banner, category, search, provider dashboard, rental, labour,
material and product pages. Configurable dimensions, frequency, available slots and safe fallback.

FR-ADS-02 Advertiser record, campaign name, creative files, localized headline/body, CTA, approved
destination/deep link, target role/category/district, dates, budget and billing method.

FR-ADS-03 Campaign workflow
draft/submitted/reviewed/approved/scheduled/active/paused/expired/rejected. Validate creative,
claims, links and policies; staff can emergency pause.

FR-ADS-04 Support fixed-duration sponsorship and optional CPM/CPC after reliable event
measurement. Reserve inventory atomically; avoid double sale of exclusive slots.

FR-ADS-05 Clearly label sponsored results; do not mix paid placement with verified status or organic
rating. Target context rather than sensitive identity data; no NIC or private chat targeting.

FR-ADS-06 Track eligible impressions, clicks, invalid traffic, spend, remaining budget and campaign
performance. Deduplicate events, reject bots and throttle delivery at cap.

FR-ADS-07 Admin preview by device/language, schedule, edit future version, approve, pause, archive
and export advertiser report. Billing and credits linked to campaign.

FR-ADS-08 No third-party ad SDK by default; add only after privacy, consent, platform policy and
security review. Never permit executable advertiser content.

Acceptance / release evidence
Test expired campaign invisibility, unsafe URL rejection, budget cap, transparent sponsorship, invalid
event rejection and pause propagation.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

12

---
<!-- page 59 -->

REQUIREMENTS / 11

Payments, invoicing and financial
controls
Separate digital platform purchases from physical goods/services. Payment methods and merchant
agreements are not yet approved.

FR-PAY-01 Digital entitlements (subscription, bid credits, in-app boosts) require app-store billing
assessment and compliant implementation; physical service/material/rental payments use permitted
external payment methods. [4,5]

FR-PAY-02 Integrate authorized payment partner using hosted checkout/tokenization where
appropriate. Do not store PAN, CVV, banking credentials or raw card data.

FR-PAY-03 Payment intent contains actor, product, amount, currency, fee/tax breakdown and
idempotency key. Server verifies signed webhook, amount/currency and provider transaction ID before
granting entitlement.

FR-PAY-04 States pending/authorized/paid/failed/cancelled/refunded/partially refunded/chargeback;
preserve immutable history. Duplicate or out-of-order webhooks must not double grant or debit.

FR-PAY-05 Invoices/receipts with unique number, seller identity, line items, tax if applicable,
currency, amount, date and status; corrections via credit note, not rewriting issued invoices.

FR-PAY-06 Daily reconciliation with gateway/store settlements, unmatched payments queue, manual
resolution with maker-checker and audit. Separate gross collections, taxes, pass-through funds and
platform revenue.

FR-PAY-07 Refund approval limits, chargeback evidence, entitlement reversal rules and customer
notifications. No unrestricted finance-admin override.

FR-PAY-08 No escrow, deposit custody, wallet balance or provider payouts until
contractual/regulatory assessment and approved partner capability. Until then, record external
settlement declarations separately. [6]

Acceptance / release evidence
Sandbox reconciliation balances; invalid signatures fail; duplicate callbacks harmless; refund and
chargeback tests pass; legal and store-policy approval before live charging.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

13

---
<!-- page 60 -->

REQUIREMENTS / 12

Legal policy register and publishing
controls
These are policy requirements and draft content directions, not legally approved final wording. Sri
Lankan counsel must confirm operator identity, obligations, commencement dates and enforceability
before launch.

LEG-01 Terms of use/customer/provider agreements: identify legal operator, contact, eligibility
(proposed 18+ for contracting), account responsibilities, marketplace intermediary role, scope of
verification, prohibited conduct, user content/IP license, limitation of liability subject to law,
termination, complaints and applicable jurisdiction. Do not waive mandatory consumer rights.

LEG-02 Privacy notice: controller and contact, purposes and lawful basis, data categories including
NIC/location, recipients/processors, cross-border handling, retention, access/correction/deletion and
other applicable rights, complaints, security and policy updates. Separate optional marketing consent;
no blanket consent for all processing.

LEG-03 Payment, cancellation, refund and subscription terms: total price/tax/fees, renewal and
cancellation, expiry, failed payment, credits, refund eligibility and timelines, chargebacks, store billing
route, physical-service payment arrangements and receipts. No platform custody or escrow until
legal/payment approval.

LEG-04 Rental terms: condition/handover, permitted use, operator competency, deposit/refund
evidence, damage and late-return process. Labour terms: employer/agency responsibility, worker
consent, wage/OT and safety obligations, attendance accuracy and incident handling. Material terms:
specification, stock, delivery, partial fulfilment, defects and returns.

LEG-05 Advertising/community/IP/safety policies: sponsored disclosure, no deceptive claims, no
sensitive targeting without lawful basis, advertiser rights, content moderation, reports/blocks,
prohibited goods/services, PPE and site safety responsibilities, escalation to appropriate authorities for
danger.

LEG-06 Dispute and appeals policy: evidence, response windows, independent review, corrective
actions, complaints and escalation; platform does not guarantee workmanship or decide legal rights.
Retention/deletion policy: schedule by category, legal holds, secure purge and retained transaction
evidence where justified.

LEG-07 Admin policy CMS: policy type, locale, version, draft body, reviewer, approval, effective time,
audience, material-change flag and archived hash. Preview and publish only reviewed versions. Store
each acceptance with user/actor, version, locale, time and channel; retain contract-time snapshot.
Notify and request renewed acceptance where needed.

LEG-08 Compliance review: PDPA No. 9 of 2022 as amended by No. 22 of 2025 (verify current
commencement with DPA/Gazette), consumer protection, electronic contracting, labour/safety,
taxation, payment regulations and store requirements. Record legal/finance sign-off and recheck
before each relevant launch.

Acceptance / release evidence
Counsel approves full published texts in all supported languages; test policy version capture,
withdrawal of optional consent, account deletion and access requests.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

14

---
<!-- page 61 -->

REQUIREMENTS / 13

Data model and integrity
Proposed PostgreSQL relational schema. UUID IDs; explicit foreign keys; timestamps with time zone;
decimal money and quantity; schema migrations versioned.

DATA-01 Identity: users, sessions, devices, otp_challenges, individual_profiles, organizations,
members, actors, actor_roles, role_permissions, addresses, branches, verification_cases/documents.

DATA-02 Marketplace: categories, category_attributes, provider_services, attribute_values,
service_areas, availability, portfolio, jobs, job_files, invitations, direct_rfqs, inspections, bids,
bid_versions, cost_items, agreements, projects, milestones, progress, changes, completion.

DATA-03 Rentals: tools, rates, inventory_units, availability_blocks, rental_requests, reservations,
rentals, rental_units, inspections, extensions, damage_claims, maintenance. Enforce non-overlap at
database level.

DATA-04 Labour: workers, skills, documents, worker_availability, requests, positions, offers,
offer_workers, assignments, assigned_workers, attendance, overtime, replacements, timesheets.

DATA-05 Materials: products, variants, stock_locations, inventory, stock_movements, reservations,
RFQs/items, supplier_quotes/versions/items, orders/items, deliveries/items, issues, returns.

DATA-06 Shared: files, activity_registry, participants, conversations, messages/receipts,
notifications/preferences, reviews/scores, cases/evidence, resolutions, corrective_actions, penalties,
appeals.

DATA-07 Revenue: plans, plan_versions, entitlements, subscriptions, credit_ledger, promotion_orders,
placements, advertisers, campaigns/versions, ad_events, payment_intents/events, invoices/lines,
refunds, settlements, fee_rules, accounting_ledger.

DATA-08 Operations: admin_roles, permissions, audit_events, CMS versions, translations,
config_versions, feature_flags, support_tickets, outbox_events, consent_records, privacy_requests,
retention_holds.

Acceptance / release evidence
Migration runs from empty database and upgrade snapshot; FK, unique, check, non-overlap, stock and
ledger constraints tested; no destructive production migration without recovery plan.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

15

---
<!-- page 62 -->

REQUIREMENTS / 14

Entity relationships and state integrity
The relational model must prevent orphaned records and preserve accepted agreements even when
profiles or prices change.

ER-01 User 1:N memberships; organization 1:N memberships; individual user or organization 1:1
actor; actor 1:N roles; role 1:N verification cases. Exactly one actor owner type per actor.

ER-02 Customer actor 1:N jobs/direct RFQs; job 1:N bids; bid 1:N immutable versions; accepted
version 1:1 agreement; agreement 1:1 project. Customer/provider must belong to the same activity.

ER-03 Tool listing 1:N units; rental N:M units via allocation; worker assignment N:M workers via
allocation; material variant 1:N stock locations; order 1:N lines; delivery N:M order lines.

ER-04 Activity registry supplies FK-backed references to conversations, reviews, cases and
notifications; enforce type/subtype mapping rather than unchecked polymorphic IDs.

ER-05 Plan 1:N versions; subscription links exact version; credit/financial ledgers append-only;
campaign 1:N versions; payment 1:N gateway events with unique external event IDs.

ER-06 Separate user/actor permissions; author_user_id and acting_actor_id recorded on significant
actions. Restrict exact location, NIC and identity files by policy.

ER-07 State transitions defined in domain services; optimistic version or row locks for concurrent
updates. Status codes not translated text. Record actor/time/reason/previous/new state.

ER-08 Index actor/status/time, category/location, conversation/time, stock and reservations; PostGIS
GiST for geo search. Archive/purge under documented retention, not indefinite blanket soft deletion.

Acceptance / release evidence
ERD and field dictionary to be finalized before schema implementation; concurrency and orphan
prevention tests required.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

16

---
<!-- page 63 -->

REQUIREMENTS / 15

API contract and integrations
REST JSON /api/v1 with OpenAPI contract, consistent errors, versioned integrations and server-side
validation.

API-01 Identity: POST /auth/otp/request, /verify, /refresh, /logout; GET /me; POST /actors/{id}/roles;
GET /actors/{id}/permissions.

API-02 Marketplace: GET /categories, /providers; POST /jobs, /direct-rfqs, /jobs/{id}/bids; POST
/bids/{id}/versions; POST /jobs/{id}/award; POST /projects/{id}/changes and /completion.

API-03 Expansion: /tools, /rental-requests, /rentals/{id}/handover; /labour-requests, /offers,
/assignments/{id}/attendance; /products, /rfqs, /orders, /deliveries.

API-04 Shared: /conversations, /messages, /files/upload-intents, /notifications, /reviews, /cases,
/support-tickets; admin endpoints under /admin with separate privilege scopes.

API-05 Revenue: /plans, /subscriptions, /entitlements, /credits, /promotions, /campaigns,
/payment-intents, /invoices; dedicated signed webhook endpoints for billing/gateway.

API-06 Cursor pagination, filtering, stable IDs, request correlation ID, structured field errors; HTTP 401
unauthenticated, 403 forbidden, 409 conflict, 422 validation, 429 rate limit. Never expose stack traces.

API-07 Idempotency key on creation/award/booking/payment; verify actor membership and object
ownership on every request; allowlist writable fields and safe response serializers.

API-08 Integrations: OTP/SMS, email, push (FCM/APNs), maps/geocoding, storage, app billing and
payment gateway; adapter interface, sandbox, timeouts, retries, circuit breakers and health
monitoring.

Acceptance / release evidence
OpenAPI schema, contract tests, webhook fixtures and integration sandbox evidence delivered before
production deployment.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

17

---
<!-- page 64 -->

REQUIREMENTS / 16

Cross-system contract and
transactional integrity
The mobile and admin SRS share these rules; the backend is the sole authority. The physical SQL
schema and OpenAPI schemas are subsequent implementation artifacts.

INT-01 User -> personal actor or organization actor -> actor role; organization membership
determines permission. All API mutations carry active actor context checked against authenticated
user. No cross-tenant reads or writes.

INT-02 Direct quote requests and open jobs use explicit request context and bid version relationships;
award within one transaction with row lock and uniqueness constraint. Exactly one active award per
job; accepted quote snapshot cannot be edited.

INT-03 Use real FK-backed activity registry or explicit typed foreign keys for reviews, disputes,
messages and payment references; never rely solely on unchecked type/id pairs. Review uniqueness
per eligible actor/activity/direction. Version category forms, legal consent and commercial terms.

INT-04 Atomic reservation of rental units/time windows, worker availability and material stock;
lock/check conflict before commit. Decimal money LKR, decimal quantities, UTC timestamps displayed
Asia/Colombo. Idempotent create/award/purchase/reserve endpoints.

INT-05 API domains: /v1/auth, /actors, /providers, /jobs, /quote-requests, /bids, /projects, /rentals,
/labour, /materials, /conversations, /reviews, /support, /billing, /config, /policies, /admin. Use cursor
pagination, request ID, standard field errors and documented 401/403/409/422/429 responses.

INT-06 DB entities for runtime management: config_versions, theme_versions, home_sections,
form_versions, feature_flags, policy_versions, consent_events, plan_versions, subscriptions,
entitlements, credit_ledger, commission_rules, campaigns, ad_events, payment_events, invoices,
refunds, audit_events and outbox. Restrict sensitive values and redact audit payloads.

Acceptance / release evidence
Integration tests prove authorization, idempotency, atomic awards/reservations and immutable
records; reconcile all monetary events.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

18

---
<!-- page 65 -->

REQUIREMENTS / 17

Security architecture and threat
controls
No application can be guaranteed vulnerability-free. Security is an engineering and operational
acceptance gate. Use OWASP ASVS, MASVS and API security guidance. [2,3]

SEC-01 Authentication: short-lived access tokens, rotating refresh tokens with reuse detection, secure
mobile storage, hashed OTP/passwords, strong admin MFA, session revocation and step-up for
sensitive actions.

SEC-02 Authorization: deny by default, role+resource ownership+actor membership checks, admin
least privilege, scoped exports and staff separation. Test BOLA/IDOR and mass assignment.

SEC-03 TLS everywhere, HSTS for web, CSRF protection for cookie sessions, secure
HttpOnly/SameSite cookies, CSP, output encoding, parameterized SQL, input validation and SSRF-safe
URL handling.

SEC-04 Secrets in managed vault/environment, no keys in repository or app; rotate, separate
environments, encrypt database/backups/private identity fields with controlled key access.

SEC-05 Files: presigned uploads, size/type allowlist, content signature, malware scan/quarantine,
private buckets, expiring authorized downloads, strip image metadata where appropriate; never
execute uploads.

SEC-06 Abuse: rate limits by account/IP/device, OTP throttling, bot controls, suspicious login
monitoring, spam limits, fraud flags with human review; protect against enumeration.

SEC-07 Audit sensitive reads/writes, admin changes, payment events and exports; append-only
restricted logs, tamper detection, alerting, redact secrets and NIC. No raw OTP in logs.

SEC-08 Mobile: no sensitive data in logs/screenshots/cache where feasible, OS secure storage, signed
releases, dependency scans, secure deep links, jailbreak/root signals only as risk inputs; no trust in
client checks.

Acceptance / release evidence
Independent security review and penetration test; remediate critical/high findings before release; test
authorization matrix and recovery of compromised sessions.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

19

---
<!-- page 66 -->

REQUIREMENTS / 18

Privacy, legal and compliance
Privacy by design for Sri Lankan users, workers and businesses. Confirm current commencement dates
and applicable duties with DPA and legal counsel. [1]

PRIV-01 Maintain data inventory and purpose/lawful basis per field; collect minimum data, distinguish
optional vs mandatory, version privacy notice and consent where needed.

PRIV-02 NIC/BR documents, worker records, exact locations, contact and finance data classified
restricted; encrypt, mask and log access. Public profiles show only necessary information.

PRIV-03 User requests: access, correction, deletion, marketing withdrawal and other applicable rights;
verify identity, assign staff, log outcomes and exceptions.

PRIV-04 Retention schedule by data category; automated deletion or anonymization after approved
period; legal/dispute hold with reason, expiry review and restricted access. Backup expiry policy
included.

PRIV-05 Vendor contracts, processor inventory, cross-border hosting review, data breach incident
workflow and notification obligations assessed by counsel. Conduct impact assessment for sensitive
processing and GPS.

PRIV-06 Terms clarify marketplace role, verification limits, provider responsibilities, cancellation, fees,
refunds, complaints, advertising and dispute process. No claims of guaranteed workmanship.

PRIV-07 Review labour supply, occupational safety, product consumer protection, tax/invoicing,
advertising and payment regulation with Sri Lankan legal/accounting advisors before enabling affected
modules.

PRIV-08 App stores: privacy disclosures/data safety, account deletion, UGC
reporting/blocking/moderation, permissions rationale and compliant billing. Recheck policies
immediately before submission. [4,5]

Acceptance / release evidence
Legal/privacy sign-off, vendor agreements, retention policy, deletion workflow and store submission
checklist completed; no claim of legal certification.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

20

---
<!-- page 67 -->

REQUIREMENTS / 19

Non-functional requirements and
resilience
Targets are proposed release acceptance criteria, to be validated against agreed traffic and hosting
budget.

NFR-01 Availability target 99.9% monthly for core API (planned exclusions defined); monitor external
dependencies and display degraded service states.

NFR-02 Initial load baseline: 10,000 registered users, 300 concurrent active sessions, 50
requests/second sustained; revise after capacity study. p95 core read <= 800 ms, write <= 1.5 s
server-side excluding external integrations.

NFR-03 Mobile initial usable screen target <= 3 s on representative mid-range phone and reasonable
4G; compress media, paginate lists, cache safe data and retry on poor networks.

NFR-04 Backup target RPO <= 15 minutes for transactional DB and RTO <= 4 hours; encrypted
point-in-time recovery, daily backups, separate account/location and quarterly restore drill.

NFR-05 Observability: uptime probes, API latency/error, queue lag, DB connections, disk, payment
reconciliation, OTP failure and fraud alerts. On-call escalation and incident runbook.

NFR-06 Accessibility target WCAG 2.2 AA where applicable; 48 dp controls recommended, 44
minimum touch target, scalable text, screen reader labels, contrast, no color-only statuses, localization
expansion.

NFR-07 Compatibility: define supported Android/iOS versions based on actual audience and store
requirements at implementation; test low-memory devices, permissions denial and offline recovery.

NFR-08 Maintainability: module tests, code review, linting, CI/CD, dependency updates, architecture
decisions, API docs, migrations, rollback and backward-compatible mobile API changes.

Acceptance / release evidence
Load report, restore drill, device matrix, accessibility review and monitoring alerts signed off on
staging/production-like environment.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

21

---
<!-- page 68 -->

REQUIREMENTS / 20

Quality assurance and acceptance
matrix
All requirements above are traceable by ID. QA must retain actual evidence, not merely tick a feature
as implemented.

QA-01 Identity: OTP reuse, duplicate mobile, revoked session, role switch, approval/rejection,
cross-tenant access. Trace FR-ID and SEC-01/02.

QA-02 Jobs: publish/edit/cancel, matching, bid revisions, concurrent award, project change,
completion correction and disputes. Trace FR-JOB/BID/PRJ.

QA-03 Rental/labour/material: concurrent availability/stock conflicts, late return, damage, partial
worker fill, overtime, replacement, partial delivery and returns. Trace FR-REN/LAB/MAT.

QA-04 Communication: unauthorized chat, upload malware, offline retry, read state, notification
preferences, report and block. Trace FR-COM and SEC-05.

QA-05 Monetization: entitlement limits, expiry, renewal, credits, campaign start/end, invalid ad
events, duplicate webhook, failed payment, refund and reconciliation. Trace FR-REV/ADS/PAY.

QA-06 Admin: every role/action, sensitive read/export, CMS version, permission revocation, financial
dual approval and audit. Trace FR-ADM.

QA-07 Non-functional: load, failover/recovery, restore, localization, accessibility, low connectivity,
security scans and independent penetration testing. Trace SEC/NFR/PRIV.

QA-08 Release severity: zero open critical/high security or data-integrity defects; zero blocker/critical
functional defects. Other defects need documented owner acceptance, mitigation and deadline.

Acceptance / release evidence
QA tracker includes requirement ID, test ID, preconditions, input, expected/actual, pass/fail, evidence,
environment, defect and approver.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

22

---
<!-- page 69 -->

REQUIREMENTS / 21

Delivery plan, operations and handover
Stage gates are proposed. Full scope remains planned; do not advertise a module as available before
it passes acceptance.

R0 Discovery/sign-off: confirm legal entity, pricing, brand, target audience, hosting, payment
approach, policies, ERD, OpenAPI and clickable UX. Approve backlog and test plan.

R1 Core production: identity, verification, search, jobs/direct quotes, bids, projects, chat, reviews,
complaints, admin/CMS/ads, configuration, monitoring and revenue-ready entitlements. Paid
boosts/subscriptions only when compliant billing is ready.

R2 Expand rentals, labour and materials independently with operational support,
inventory/attendance integrity, safety checks and dispute handling; pilot before island-wide rollout.

R3 Enable approved physical transaction payments/commissions, enterprise staff tools and advanced
analytics. No custody without approval.

OPS-01 Release pipeline: branch protection, review, automated tests, SAST/SCA/secrets scan, staging
migration, UAT, signed mobile build, canary/gradual rollout, monitoring and rollback.

OPS-02 Runbooks: outage, security incident, lost admin account, payment mismatch, stuck queue,
backup restore, unsafe listing and provider dispute. Assign primary and backup staff.

OPS-03 Handover: source code, build scripts, migration/seed scripts, infrastructure configuration, API
docs, ERD/data dictionary, design files, test results, credential ownership list, licenses and deployment
instructions.

OPS-04 Maintenance: scheduled patches, monthly metrics, quarterly access/restore review, annual or
major-change security review, supported-version policy and backlog change control.

Acceptance / release evidence
Owner can deploy a fresh staging instance, restore backup, revoke vendor access and release an
update without original developer dependency.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

23

---
<!-- page 70 -->

REQUIREMENTS / 22

Business viability and owner decisions
Revenue is not profit. Validate willingness to pay and operating costs before committing to acquisition
targets.

FIN-01 Illustrative monthly scenario only: 200 Individual Pro x LKR 2,000 = 400,000; 40 Business x
5,000 = 200,000; 15 Supplier x 10,000 = 150,000; 50 boosts x 1,000 = 50,000. Gross revenue = LKR
800,000 before deductions.

FIN-02 Illustrative operating costs: infrastructure 70,000; OTP/maps/storage 40,000;
support/moderation 180,000; development/maintenance 150,000; marketing 120,000; billing/refund
allowance 80,000. Total 640,000; illustrative operating surplus 160,000 before tax and initial build
cost. Not a forecast.

FIN-03 Break-even: contribution per paid provider = net subscription revenue minus variable
servicing cost; required paying providers = remaining fixed costs / contribution. Model actual
app-store fees, taxes, refunds, acquisition cost and churn.

DEC-01 Owner to approve legal operator, IP ownership, initial budget, phase scope, launch geography,
brand palette and customer/provider support staffing.

DEC-02 Approve plan prices, free bid cap, boost inventory, billing/refund/cancellation policies, ad
formats and revenue recognition with accountant.

DEC-03 Select OTP, maps, hosting, storage and payment providers; confirm merchant eligibility,
app-store billing, data region and vendor contracts.

DEC-04 Approve retention schedule, age eligibility, verification requirements, dispute SLA, worker
safety policy and admin permission matrix.

DEC-05 Before coding: finalize physical ERD/SQL, exact API schemas, state transition matrix,
screen-by-screen wireframes, estimate and acceptance tracker. These are companion implementation
artifacts, not falsely claimed complete here.

Acceptance / release evidence
Signed commercial model, budget and requirements baseline; measure actual conversion, churn, cost
and margin during pilot.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

24

---
<!-- page 71 -->

REQUIREMENTS / 23

References and release sign-off
Official guidance reviewed for the current specification; recheck before launch. This is not legal advice
or a hosting guarantee.
Hosting https://www.exclusivehosting.net/hosting/multi-exclusive-plan/ and
https://www.exclusivehosting.net/hosting/compare-plans/
Data protection https://www.dpa.gov.lk/Background and https://dpa.gov.lk/ (PDPA and amendment;
confirm current gazettes and requirements).
Apple https://developer.apple.com/app-store/review/guidelines/ (digital purchase and physical
goods/service distinctions, user content and privacy).
Google https://support.google.com/googleplay/android-developer/answer/9858738 (payments policy).
Digital features normally require applicable store billing unless an exception applies.
Security https://owasp.org/projects/ASVS/ ; https://mas.owasp.org/ ; https://owasp.org/API-Security/
Approval Product owner: __________________ Date: __________
Approval Technical lead: __________________ Date: __________
Approval Security / QA: __________________ Date: __________
Approval Legal / finance: __________________ Date: __________

Acceptance / release evidence
Approve scope, architecture and commercial/legal decisions; track amendments through change
control.

IRONWORKS.LK / ADMIN & BACKEND SRS / V2.0

25
