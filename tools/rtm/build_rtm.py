"""Build the WP-00 Requirements Traceability Matrix from parsed spec IDs.

Input : /home/claude/src/ids.json (parsed from the V5 PDF)
Output: docs/planning/01_Requirements_Traceability_Matrix.csv
"""
import csv, json, re, sys

OUT = sys.argv[1]
import os
data = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'ids.json')))
order, res = data['order'], data['res']

# Manual text for IDs whose statement starts with lowercase in the PDF
res['ARC-02'] = {'tag': '', 'text': 'ironworks.lk public website; api.ironworks.lk stable HTTPS API; admin.ironworks.lk restricted web console; staging.ironworks.lk protected non-production environment. Separate DBs, secrets, storage, store and billing sandbox credentials.'}
res['WP-09'] = {'tag': '', 'text': 'Production readiness: load/restore, penetration test, legal policies, store metadata, release signing, support coverage, incident runbooks, staged rollout and monitoring. Exit: all gates signed.'}
res['WP-10'] = {'tag': '', 'text': 'Continuous operation: patches, support, fraud review, metrics, backups, periodic access reviews, billing reconciliation, dependency upgrades and feature backlog.'}

res['WP-08']['text'] = res['WP-08']['text'].split(' WP-09')[0]

V2_SHARED = {'BR', 'ARC', 'API', 'INT', 'SEC', 'PRIV', 'NFR', 'QA', 'OPS'}
V2_MOBILE = {'FR-ID', 'FR-DIS', 'FR-JOB', 'FR-BID', 'FR-PRJ', 'FR-REN', 'FR-LAB', 'FR-MAT', 'FR-COM', 'FR-TRU', 'MOB-R', 'MOB-C', 'UX'}
V2_ADMIN = {'INF', 'FR-ADM', 'ADM-UI', 'CFG', 'BRAND', 'REV-C', 'FR-REV', 'FR-ADS', 'FR-PAY', 'LEG', 'DATA', 'ER', 'FIN', 'DEC'}
V3 = {'P3', 'WH', 'GEO', 'LOC', 'CFG3', 'REV3', 'TECH3', 'SAFE3', 'UI3', 'DEV3'}
V4 = {'CAT', 'WP', 'LA'}
V5 = {'SUR', 'UX5', 'TR5', 'TRUST5', 'WORK5', 'ADM5', 'REL5'}

def prefix(i):
    return re.sub(r'-?[0-9]+$', '', i)

def source(p):
    if p in V5: return 'V5'
    if p in V4: return 'V4'
    if p in V3: return 'V3'
    if p in V2_SHARED: return 'V2-Mobile + V2-Admin (shared, one implementation)'
    if p in V2_MOBILE: return 'V2-Mobile'
    if p in V2_ADMIN: return 'V2-Admin'
    return '?'

# prefix -> module, type, release, priority, tickets, acceptance tests
P = {
 'SUR':   ('Surfaces / platform', 'Functional', 'R1', 'Must', 'IW-005;IW-050;IW-051;IW-055;IW-060', 'AT-SUR'),
 'UX5':   ('UX / accessibility', 'Functional+NFR', 'R1', 'Must', 'IW-009;IW-061;IW-062;IW-066;IW-113', 'AT-UX'),
 'TR5':   ('Translation', 'Functional', 'R1', 'Must', 'IW-022;IW-044', 'AT-TR'),
 'TRUST5':('Trust & privacy', 'Functional+Security', 'R1', 'Must', 'IW-016;IW-017;IW-018;IW-045', 'AT-TRUST'),
 'WORK5': ('Employment / work', 'Functional', 'R2', 'Should (legal-gated)', 'IW-094', 'AT-WORK'),
 'ADM5':  ('Admin control / revenue', 'Functional', 'R1', 'Must', 'IW-021;IW-027;IW-056;IW-071', 'AT-ADM'),
 'REL5':  ('Governance / release', 'Process / Gate', 'R0-R3', 'Must', 'IW-001;IW-110;IW-111;IW-114', 'AT-REL'),
 'CAT':   ('Catalogue / forms / quotes', 'Functional', 'R1', 'Must', 'IW-024;IW-025;IW-031;IW-034;IW-037', 'AT-CAT'),
 'WP':    ('Work package (delivery)', 'Process', 'R0-R3', 'Must', '', 'AT-REL'),
 'LA':    ('Launch / operations', 'Process / Gate', 'R0-pilot', 'Must', 'IW-008;IW-110;IW-111;IW-112;IW-114;IW-120', 'AT-REL'),
 'P3':    ('Product / navigation', 'Functional', 'R1', 'Must', 'IW-010;IW-013;IW-061', 'AT-UX'),
 'WH':    ('Industrial property', 'Functional', 'R1b', 'Must (gated)', 'IW-080;IW-081', 'AT-WH'),
 'GEO':   ('Location & alerts', 'Functional', 'R1', 'Must', 'IW-023;IW-034;IW-035', 'AT-GEO'),
 'LOC':   ('Localization', 'Functional', 'R1', 'Must', 'IW-022;IW-060', 'AT-TR'),
 'CFG3':  ('Configuration / admin RBAC', 'Functional+Security', 'R1', 'Must', 'IW-020;IW-021;IW-025;IW-026', 'AT-CFG'),
 'REV3':  ('Revenue / ads', 'Functional', 'R1 foundation; live billing gated', 'Must (flag off)', 'IW-070;IW-071;IW-072', 'AT-REV'),
 'TECH3': ('Architecture / API', 'Technical', 'R0', 'Must', 'IW-001;IW-005', 'AT-API'),
 'SAFE3': ('Security / privacy', 'Security', 'R1', 'Must', 'IW-011;IW-012;IW-014;IW-016;IW-018;IW-007', 'AT-SEC'),
 'UI3':   ('Screens', 'Functional', 'R1/R1b', 'Must', 'IW-009;IW-060..066;IW-055', 'AT-UX'),
 'DEV3':  ('Dev process', 'Process', 'R0', 'Must', 'IW-002;IW-007', 'AT-REL'),
 'BR':    ('Business rules', 'Business', 'R0-R3', 'Must', 'IW-001', 'AT-GOV'),
 'ARC':   ('Architecture', 'Technical', 'R0', 'Must', 'IW-005;IW-016;IW-034', 'AT-API'),
 'FR-ID': ('Identity', 'Functional', 'R1', 'Must', 'IW-010;IW-011;IW-012;IW-013;IW-017', 'AT-ID'),
 'FR-DIS':('Discovery / provider profile', 'Functional', 'R1', 'Must', 'IW-030;IW-031;IW-046;IW-061', 'AT-DIS'),
 'FR-JOB':('Jobs / RFQ', 'Functional', 'R1', 'Must', 'IW-032;IW-033;IW-036', 'AT-JOB'),
 'FR-BID':('Bids / award', 'Functional', 'R1', 'Must', 'IW-037;IW-038', 'AT-BID'),
 'FR-PRJ':('Projects', 'Functional', 'R1', 'Must', 'IW-039', 'AT-PRJ'),
 'FR-REN':('Equipment rental', 'Functional', 'R2', 'Must (gated)', 'IW-091', 'AT-REN'),
 'FR-LAB':('Labour supply', 'Functional', 'R2', 'Must (gated)', 'IW-092', 'AT-LAB'),
 'FR-MAT':('Materials', 'Functional', 'R2', 'Must (gated)', 'IW-093', 'AT-MAT'),
 'FR-COM':('Messaging / notifications / support', 'Functional', 'R1', 'Must', 'IW-035;IW-040;IW-043;IW-064', 'AT-COM'),
 'FR-TRU':('Reviews / cases / disputes', 'Functional', 'R1', 'Must', 'IW-041;IW-042', 'AT-TRU'),
 'MOB-R': ('Mobile monetization UX', 'Functional', 'R1 UI; live billing gated', 'Must (flag off)', 'IW-070;IW-071;IW-072;IW-065', 'AT-REV'),
 'MOB-C': ('Mobile config / legal UX', 'Functional', 'R1', 'Must', 'IW-021;IW-028;IW-060;IW-065', 'AT-CFG'),
 'UX':    ('Mobile UX', 'Functional', 'R1', 'Must', 'IW-009;IW-060..066', 'AT-UX'),
 'SEC':   ('Security', 'Security', 'R1 (all releases)', 'Must', 'IW-011;IW-012;IW-014;IW-015;IW-016;IW-007;IW-111', 'AT-SEC'),
 'PRIV':  ('Privacy / legal', 'Compliance', 'R1 (all releases)', 'Must', 'IW-018;IW-028', 'AT-PRIV'),
 'NFR':   ('Non-functional', 'NFR', 'Pilot targets INF-04/05; scaled NFR later', 'Must', 'IW-110;IW-066', 'AT-NFR'),
 'API':   ('API contract', 'Technical', 'R1 (per slice)', 'Must', 'IW-001;IW-005', 'AT-API'),
 'INT':   ('Transactional integrity', 'Technical', 'R1', 'Must', 'IW-010;IW-038;IW-034', 'AT-API'),
 'QA':    ('QA', 'Process', 'All', 'Must', 'IW-001;IW-007', 'AT-REL'),
 'OPS':   ('Operations', 'Process', 'R0-R3', 'Must', 'IW-007;IW-008;IW-120', 'AT-REL'),
 'INF':   ('Hosting / infrastructure', 'Technical', 'R0', 'Must', 'IW-004;IW-008;IW-110', 'AT-INF'),
 'FR-ADM':('Admin operations', 'Functional', 'R1', 'Must', 'IW-020;IW-055;IW-056', 'AT-ADM'),
 'ADM-UI':('Admin UI', 'Functional', 'R1', 'Must', 'IW-020;IW-055;IW-056', 'AT-ADM'),
 'CFG':   ('Configuration', 'Functional', 'R1', 'Must', 'IW-021;IW-024;IW-025;IW-026;IW-027', 'AT-CFG'),
 'BRAND': ('Brand / theme', 'Functional', 'R1', 'Should', 'IW-027', 'AT-CFG'),
 'REV-C': ('Revenue engine', 'Functional', 'R1 foundation; live billing gated', 'Must (flag off)', 'IW-070', 'AT-REV'),
 'FR-REV':('Subscriptions', 'Functional', 'R1 foundation; live billing gated', 'Must (flag off)', 'IW-070;IW-072', 'AT-REV'),
 'FR-ADS':('Advertising', 'Functional', 'R1 foundation', 'Must', 'IW-071', 'AT-REV'),
 'FR-PAY':('Payments', 'Functional', 'R3 (sandbox earlier)', 'Gated', 'IW-072;IW-100', 'AT-REV'),
 'LEG':   ('Legal policies', 'Compliance', 'Before pilot', 'Must', 'IW-028', 'AT-PRIV'),
 'DATA':  ('Data model', 'Technical', 'R0 design; per slice', 'Must', 'IW-001', 'AT-API'),
 'ER':    ('Entity relationships', 'Technical', 'R0 design; per slice', 'Must', 'IW-001', 'AT-API'),
 'FIN':   ('Business viability', 'Business', 'R0', 'Info (illustrative)', 'IW-001', 'AT-GOV'),
 'DEC':   ('Owner decisions', 'Governance', 'R0', 'Must', 'IW-001', 'AT-GOV'),
}

# Specific overrides: id -> dict of fields
O = {
 'SUR-01': {'tickets': 'IW-050', 'module': 'Public website'},
 'SUR-02': {'tickets': 'IW-006;IW-060..066'},
 'LOC-01': {'tickets': 'IW-006;IW-022;IW-060'},
 'TECH3-01': {'tickets': 'IW-001;IW-005;IW-130'},
 'SUR-03': {'tickets': 'IW-014;IW-020;IW-055', 'module': 'Admin web'},
 'SUR-04': {'tickets': 'IW-051;IW-052', 'module': 'Provider/business portal'},
 'SUR-05': {'tickets': 'IW-004;IW-005;IW-008', 'release': 'R0', 'module': 'API / environments'},
 'TR5-03': {'release': 'R1 (disabled until privacy review)', 'priority': 'Should (gated)', 'tickets': 'IW-044'},
 'WORK5-03': {'release': 'R1 (job matching) / R2 (employment alerts)', 'tickets': 'IW-034;IW-094'},
 'WH-06': {'release': 'R2', 'tickets': 'IW-090'},
 'WH-07': {'release': 'R1b/R2', 'tickets': 'IW-081;IW-090;IW-055'},
 'WH-08': {'release': 'R1b/R2', 'tickets': 'IW-081;IW-090'},
 'BR-02': {'release': 'R2', 'notes': 'Release sequencing overridden by P3-04 / REL5-02 (property R1b).'},
 'BR-06': {'tickets': 'IW-001;IW-101', 'notes': 'Overridden by P3-04 and REL5-02 (adds R1b property; employment R2).'},
 'BR-07': {'priority': 'Must (exclusion)'},
 'ARC-03': {'notes': 'Overridden by V3 to add property module; modular monolith retained.'},
 'FR-ID-03': {'notes': 'Overridden by P3-01: adds PROPERTY_PROVIDER and ADVERTISER capability.'},
 'UX-02': {'notes': 'Extended by P3-02 (Search tabs) and UX5-02 (consistent bottom nav).'},
 'UX-03': {'notes': 'Potential conflict with UX5-02 consistent bottom nav for all modes; see DEC register C-03.'},
 'API-03': {'notes': 'Extended by TECH3-04 (property, alerts, config endpoints).'},
 'DATA-03': {'notes': 'Extended by TECH3-05 property entities.'},
 'INT-05': {'notes': '/v1 shorthand = /api/v1 (V3 sec.01). Not a separate API.'},
 'NFR-01': {'release': 'Scaled launch', 'notes': 'Pilot uses INF-04 (99.5%). Not claimed achieved.'},
 'NFR-02': {'release': 'Scaled launch', 'notes': 'Pilot uses INF-04 (50 concurrent).'},
 'NFR-04': {'release': 'Scaled/paid launch', 'notes': 'Pilot uses INF-05 RPO 24h / RTO 8h.'},
 'INF-04': {'release': 'Pilot'}, 'INF-05': {'release': 'Pilot'}, 'INF-06': {'release': 'When host gates fail'},
 'CAT-04': {'tickets': 'IW-037;IW-038'},
 'CAT-05': {'tickets': 'IW-034'},
 'CAT-06': {'tickets': 'IW-024;IW-056'},
 'CAT-02': {'tickets': 'IW-025;IW-032'},
 'CAT-03': {'tickets': 'IW-030;IW-031'},
 'FR-PAY-08': {'priority': 'Must (exclusion)'},
 'FR-ADS-08': {'notes': 'AdMob (MOB-R04) requires this review first.'},
 'MOB-R04': {'notes': 'Optional AdMob blocked until FR-ADS-08 privacy/policy review.'},
 'REV3-04': {'notes': 'CPM/CPC disabled until metering approved (also FR-ADS-04).'},
 'WP-00': {'tickets': 'IW-001', 'release': 'R0', 'status': 'In progress (this package; awaiting owner approval)'},
 'WP-01': {'tickets': 'IW-003', 'release': 'R0'},
 'WP-02': {'tickets': 'IW-010..018', 'release': 'R1'},
 'WP-03': {'tickets': 'IW-020..028', 'release': 'R1'},
 'WP-04': {'tickets': 'IW-030..046', 'release': 'R1'},
 'WP-05': {'tickets': 'IW-060..066', 'release': 'R1'},
 'WP-06': {'tickets': 'IW-080;IW-081;IW-090', 'release': 'R1b/R2'},
 'WP-07': {'tickets': 'IW-070;IW-071;IW-072', 'release': 'R1 foundation'},
 'WP-08': {'tickets': 'IW-091;IW-092;IW-093', 'release': 'R2'},
 'WP-09': {'tickets': 'IW-110..114', 'release': 'Pre-pilot / pre-public'},
 'WP-10': {'tickets': 'IW-120', 'release': 'Ongoing'},
 'DEV3-02': {'notes': 'Work order reconciled with V4 WP order in 09_Tickets doc.'},
 'P3-04': {'release': 'R0-R3'},
 'REV3-06': {'notes': 'Example figures illustrative only; not a forecast.'},
 'FIN-01': {'notes': 'Illustrative only.'}, 'FIN-02': {'notes': 'Illustrative only.'},
 'UX5-04': {'tickets': 'IW-066;IW-113'},
 'TRUST5-05': {'tickets': 'IW-042;IW-028;IW-095'},
 'LOC-02': {'tickets': 'IW-022'},
 'GEO-04': {'tickets': 'IW-023;IW-034;IW-055'},
 'FR-ID-04': {'tickets': 'IW-010;IW-013'},
 'FR-ID-07': {'tickets': 'IW-012;IW-018;IW-065'},
 'FR-COM-08': {'tickets': 'IW-043'},
 'SEC-08': {'tickets': 'IW-060;IW-066;IW-111'},
}

OWNER_DECISION = {'DEC-01','DEC-02','DEC-03','DEC-04','DEC-05','REL5-04','BR-07','WORK5-01','WORK5-04','REV3-01','REV3-04','REV3-05','FR-REV-02','FR-PAY-01','FR-PAY-08','LEG-08','PRIV-07','WH-01','WH-07','TR5-03','CAT-01','FIN-03','BRAND-01','UX-08'}

# dedupe / overlap groups (for "Related IDs")
GROUPS = [
 ['UX-02','P3-02','UX5-02','UI3-01'],
 ['LOC-01','LOC-02','TR5-01','TR5-05','FR-ID-01'],
 ['CFG-01','CFG3-01','CFG-06','ADM5-01','MOB-C01','BRAND-04'],
 ['CFG-02','CFG-03','CFG3-02','CAT-02','MOB-C06'],
 ['CFG-07','CFG3-04','ADM-UI04','BRAND-03'],
 ['FR-ADM-06','CFG3-05','SUR-03'],
 ['REV-C01','FR-REV-02','REV3-01','MOB-R01'],
 ['REV-C04','FR-REV-05'],
 ['FR-ADS-01','FR-ADS-02','FR-ADS-03','REV3-02','REV3-03','REV3-04','ADM5-02'],
 ['FR-PAY-01','REV3-05','MOB-R02','MOB-R05'],
 ['REV-C06','REV3-06','FR-PAY-06','ADM5-03','FR-ADM-01','ADM-UI01'],
 ['GEO-02','GEO-03','CAT-05','WORK5-03','FR-JOB-04'],
 ['FR-DIS-02','CAT-03','UX5-03','WH-04'],
 ['FR-BID-04','INT-02','CAT-04'],
 ['FR-ID-06','TRUST5-03','TRUST5-04','PRIV-02','SAFE3-02'],
 ['SEC-01','SAFE3-01','FR-ID-01'],
 ['P3-04','REL5-02','BR-06','DEV3-02'],
 ['ARC-01','TECH3-01','SUR-05','ARC-02'],
 ['ARC-05','TECH3-02','DEV3-01','REL5-01'],
 ['API-06','API-07','TECH3-03','INT-05'],
 ['INF-01','INF-02','LA-01','TECH3-01'],
 ['LA-02','SAFE3-04','REL5-03','QA-07','QA-08'],
 ['LA-03','PRIV-08','SAFE3-03','MOB-C04'],
 ['DEC-01','DEC-02','DEC-03','DEC-04','DEC-05','REL5-04'],
 ['TRUST5-01','FR-ID-05','P3-03'],
 ['FR-TRU-08','TRUST5-05'],
 ['FR-LAB-01','CAT-01','WORK5-01'],
]
related = {}
for g in GROUPS:
    for i in g:
        related.setdefault(i, set()).update(x for x in g if x != i)

# Implementation progress (docs/planning/13_Progress_Tracker.md). Only what tests prove; "Partial" when
# the requirement has parts not built yet. Updated per ticket.
PROGRESS = {
 'FR-LAB-07': 'Partial - IW-099 replacement (provider proposes an eligible, free worker; customer approves), extension (either side; other approves), removal (customer, with reason, from today), one open change per worker, DB still refuses double booking; safety incidents by either side, visible to staff; app (IW-099m) and website (IW-099w) screens. Absence flows use attendance states',
 'TRUST5-05': 'Partial - IW-095 backend (module `safety` off until approved): report listings, posts, reviews and accounts (reasons incl. scam/fee request/unsafe = urgent), one open report per target, daily limit, reporter never revealed, staff queue with take/close + note (step-up), reporter told only "reviewed"; block stops new contact and messages both ways in all six messaging modules while agreed work keeps status actions; app menu on listing pages IW-095m and website IW-095w; conversations (consented message evidence) and provider profiles IW-096; scam guidance text and human escalation SLA pending',
 'QA-04': 'Partial - report and block tested (SafetyTest: duplicate, limit, privacy, both-way block, guard coverage in every messaging module); unauthorized chat covered per module tests; offline/upload items pending',
 'WORK5-01': 'Partial - IW-094 backend (module `employment` off until OD-14): verified employers publish vacancies with a no-fee confirmation, worker profiles, consented field-by-field sharing, application timeline, messages, matching alerts, expiry; app IW-094m (job board, consented sharing, no-fee publish); website IW-094w (worker side); legal review OD-14',
 'WORK5-02': 'Partial - IW-094 backend: private worker profile (skills, experience, qualifications, languages, availability, districts) shared per application by consent; application statuses submitted/viewed/shortlisted/interview/offer/accepted/rejected/withdrawn with append-only events; app IW-094m and website IW-094w',
 'WORK5-04': 'Partial - IW-094 backend: staff pause/release of vacancies with a note (moderation.act + step-up), no applicant data in the admin; Report/Block across modules next',
 'DATA-04': 'Partial - IW-093 merged (materials); in review IW-092 (labour workers, requests, offers, offer workers, assignments with EXCLUDE no-overlap, attendance with history, messages)',
 'FR-LAB-01': 'Partial - in review IW-092 (labour provider role with verification; worker records without own login; no NIC/phone collected. Teams/agencies and documents later)',
 'FR-LAB-02': 'Partial - IW-092 skills, experience, district, day and overtime rate; IW-100 self-declared certificates (text, expiry flagged, marked not checked; documents need OD-12), work radius, preferred shift, available-from (blocks offers starting earlier). Night/weekend rates and travel/meal needs later',
 'FR-LAB-03': 'Partial - IW-092 several skills x quantity, district/area, dates, hours, facilities, safety, budget; IW-100 shift (day/night), urgent (first in provider feed), long term, qualifications, customer provides transport/meals/accommodation',
 'FR-LAB-04': 'Partial - IW-092 offers naming own workers and rates, compare, accept with DB no-overlap; IW-099 partial fulfilment (several offers until each skill is filled, over-fill refused, finish hiring; providers see only their own workers); app IW-099m, website IW-099w',
 'FR-LAB-05': 'Partial - IW-092 provider records check-in/out; IW-099 daily customer site code (keyed hash, 5 tries); IW-100 offline entries keep the device time (≤7 days, never moved) and an optional check-in location only with consent (inside Sri Lanka, rounded ~11 m, visible to the two parties, deleted after labour.location_retention_days, mark kept). QR scan later',
 'FR-LAB-06': 'Partial - in review IW-092 (five attendance states, edits keep history and return for review, customer confirms/disputes, overtime approved separately, confirmed days locked)',
 'FR-LAB-08': 'Partial - IW-092 timesheet from confirmed days and approved overtime; IW-100 weekly (Monday start) and monthly totals that add up exactly to worker totals. Legal review of labour obligations still required',
 'WH-01': 'Partial - in review IW-081 (PROPERTY_PROVIDER owner/agent; drafts while pending; submit needs verified authority via existing verification; no public deed/NIC/address)',
 'WH-02': 'Partial - in review IW-081 (RENT/LEASE, J.xx types, all listed facility fields, private encrypted exact address/point. Photos/floor plans/video later, OD-12)',
 'WH-03': 'Partial - in review IW-081 (pricing fields, known upfront total only, moderation states, separate occupancy, reconfirmation and expiry with notice)',
 'WH-04': 'Partial - IW-081 search/filters/favourites/approximate point; IW-095/096 report; IW-097 radius search on public points with distance sort, compare up to four, saved searches with daily alerts (backend + website; app IW-097m without radius). Map view waits for a map tile provider decision; share = public page link',
 'WH-05': 'Partial - in review IW-081 (inquiry fields, answer/details/decline, viewings with alternative/confirm/cancel/no-show/complete, exclusive slot EXCLUDE, logged address disclosure, messages)',
 'WH-07': 'Partial - in review IW-081 (moderation: approve/changes/reject/pause; staff cannot edit terms. Duplicates/scams via Report-Block later)',
 'WH-06': 'Partial - in review IW-090 (versioned frozen offers, exact-version acceptance with lease-terms acknowledgement, owner confirm/decline, cancel, DB one-winner, append-only handover/notice/payment-declaration/return records; no custody)',
 'WH-08': 'Partial - IW-081 merged; in review IW-090 (two concurrent exclusive lease acceptances produce one winner; version changes preserve offers)',
 'FR-MAT-01': 'Partial - in review IW-093 (supplier role with verification; district/area, collection and delivery fee. Branches and service zones later)',
 'FR-MAT-02': 'Partial - in review IW-093 (categories, brand, SKU, unit, size/thickness/grade/colour/length/weight/standard attributes, minimum order, stock status, staff moderation. Images/technical sheets later (OD-12))',
 'FR-MAT-03': 'Partial - in review IW-093 (fixed or ask-for-price; exact stock with immutable movement ledger, reservations, low-stock level, adjustment reasons. Tiered/wholesale prices and several stock locations later)',
 'FR-MAT-04': 'Partial - IW-093 search by category/district/words/in stock; IW-098 multi-line RFQ/BOQ (1–50 lines, quantities, specs, required date, delivery/collection, site access shown only to the accepted supplier, alternatives allowance) with supplier feed and matching alerts (backend IW-098, app IW-098m, website IW-098w). Product compare later; IW-102 compare up to four listed products with supplier verification and completed-order count (API, website, app)',
 'FR-MAT-05': 'Partial - IW-098 supplier quote versions (immutable in the database) with availability, offered spec/alternative, quantity, unit rate, delivery, loading, discount, tax, server-computed totals, validity up to 60 days; customer accepts the exact current, valid version; one accepted quote per request (DB); messages per quote (backend IW-098, app IW-098m, website IW-098w); IW-101 the accepted version becomes a confirmed tracked order with one line per available item (money copied exactly)',
 'FR-MAT-06': 'Partial - in review IW-093 (direct order only for fixed price with stock; atomic reservation, no overselling, release on decline/expiry/cancel)',
 'FR-MAT-07': 'Partial - IW-093 (placed/confirmed/preparing/ready/dispatched/delivered/disputed/completed/cancelled/declined/expired; delivered never above ordered (DB CHECK)); IW-101 quote orders delivered and disputed per line (never above the quoted line, DB CHECK)',
 'FR-MAT-08': 'Partial - in review IW-093 (receipt confirmation, wrong/damaged/missing/quality reports with wish, supplier agree/reject, return stock movement; history kept)',
 'DATA-03': 'Partial - in review IW-091 (items, units, blocks with EXCLUDE no-overlap per unit, bookings, handover/return records, charges, unit logs, messages)',
 'FR-REN-01': 'Partial - in review IW-091 (listing with category, brand/model, specs, condition, units; verified role to publish. Branches, delivery radius, hours, images/manuals later (images need OD-12))',
 'FR-REN-02': 'Partial - in review IW-091 (day/week/month/hour rates, deposit, disclosed charges, operator and delivery shown before request; price saved on booking)',
 'FR-REN-03': 'Partial - in review IW-091 (units with internal code, private serial, condition, status and check/maintenance log; calendar blocks for bookings, maintenance and manual)',
 'FR-REN-04': 'Partial - in review IW-091 (search by category/district/dates with free units; request with quantity, delivery, operator, site district/area, purpose, access; price and deposit summary. Private documents later (OD-12))',
 'FR-REN-05': 'Partial - in review IW-091 (accept (atomic reservation, DB EXCLUDE), decline, propose dates; unanswered requests expire; stale confirmed bookings released)',
 'FR-REN-06': 'Partial - in review IW-091 (handover record (units, condition, accessories, meter, fuel, deposit) with customer acknowledgement; extension subject to availability. Photos and issue reports later)',
 'FR-REN-07': 'Partial - in review IW-091 (return inspection, itemised late/damage/other charges accepted or disputed; deposit recorded only, returned amount stated, never more than received)',
 'FR-REN-08': 'Partial - in review IW-091 (complete; returned units need a recorded check before rentable again. Reviews of rentals later)',
 'FR-TRU-01': 'Partial - in review IW-041 (review only by the customer who accepted the quote, after marking the job completed; one per job; rating 1-5 + text; DB CHECKs)',
 'FR-TRU-02': 'Partial - in review IW-041 (provider replies once; public average and recent reviews without customer identity; staff hide with reason, never edit; app, website)',
 'FR-COM-05': 'Partial - in review IW-035 (in-app notification centre: new request to matching providers, new quote, accepted/declined, new message (one unread per conversation), review, reply; IDs and short labels only; read-all; purge after 90 days). Push (FCM) and SMS need owner-approved accounts',
 'FR-JOB-01': 'Partial - merged IW-032 PR #44 (customer posts a request for an enabled service: title, description, district + area only, timing, optional budget; app, website and API; max 10 open, rate-limited)',
 'FR-JOB-02': 'Partial - merged IW-032 PR #44 (matching = provider listed + service + district; feed never shows the customer identity; own requests excluded)',
 'FR-JOB-03': 'Partial - merged IW-032 PR #44 (open / awarded / cancelled / expired after 14 days by hourly job; staff hide with reason). Dynamic forms with IW-025',
 'FR-BID-01': 'Partial - merged IW-037 PR #44 (one quote per provider per request: amount, basis fixed/hourly/daily/per_unit/estimate, includes, start, duration, validity, message; DB CHECKs)',
 'FR-BID-02': 'Partial - merged IW-037 PR #44 (revisions raise the version; withdraw; expired or withdrawn quotes cannot be accepted)',
 'FR-BID-03': 'Partial - merged IW-037 PR #44 (customer compares quotes cheapest first, basis always shown; accept one -> request awarded and others declined in one transaction; one accepted quote per request enforced by a unique index)',
 'FR-COM-01': 'Partial - merged IW-040 PR #44 (private conversation per quote between the customer and that provider; app and website; unread counts)',
 'FR-COM-02': 'Partial - merged IW-040 PR #44 (only the two sides can read; other providers and staff cannot - tested; text escaped on output). Attachments, block/report and push later',
 'FR-DIS-01': 'Partial - merged IW-031 PR #43 (public directory by service/family, district and words over names, category titles and search words; app list and website /providers). Radius search and ranking later',
 'FR-DIS-02': 'Partial - merged IW-031 PR #43 (public projection only: name, bio, experience, team, districts, services and prices, verification scope/date; never phone, NIC, address, documents or internal IDs - tested)',
 'FR-DIS-03': 'Partial - merged IW-031 PR #43 (listed only when published, active provider role, not suspended, not hidden by staff, with services and districts)',
 'FR-DIS-04': 'Partial - merged IW-030 PR #43 (own public profile in app: details, published switch, status with reasons; staff hide with reason)',
 'FR-DIS-05': 'Partial - merged IW-030 PR #43 (services per enabled leaf, max 30)',
 'FR-DIS-06': 'Partial - merged IW-030 PR #43 (price basis fixed/starting/hourly/daily/per_unit/quote_only with DB CHECKs; never mixed)',
 'FR-DIS-07': 'Partial - merged IW-030 PR #43 (districts served, max 25). Availability calendar and portfolio photos later',
 'CAT-01': 'Partial - merged IW-024 PR #42 (11 families / 224 leaves from the reviewed seed; immutable codes; never deleted, switched off instead; public tree in en/si/ta with ETag; app Browse services and website /services). Forms (IW-025) and synonym search (IW-031) follow',
 'CAT-06': 'Partial - merged IW-024 PR #42 (idempotent import with dry run; whole file validated first; staff-edited titles and switched-off categories kept on re-import). Admin upload preview/rollback later',
 'SUR-01': 'Partial - merged IW-050 part 1 PR #41; services page in review IW-024 (responsive home in en/si/ta with remembered language, SMS-code sign-in for people without the app sharing the app account, account page with name and language, maintenance page, company footer from Settings, sponsored adverts with counted links, strict CSP). Category/district browse, listings, requests, invoices, support and SEO pages follow; IW-103 SEO: canonical + hreflang (en/si/ta + x-default) and Open Graph on clean public pages in production only, X-Robots-Tag noindex on private/filtered/error pages, staging and the API, dynamic robots.txt and sitemap.xml (enabled modules, guest-visible items only, no structured data)',
 'MOB-R04': 'Partial - in review IW-071m (direct campaign banners on Home only, always marked Sponsored, https links open outside the app, no ads on sign-in/identity/payment/support screens; AdMob not used). Report-ad button and frequency limits later',
 'MOB-R03': 'Partial - in review IW-071m (advertiser chooses placement and dates, sees price per day x days, sponsored disclosure, pending/approved/active/paused/ended/rejected and counts; no promise of results). Listing boosts with marketplace listings',
 'FR-ADS-01': 'Partial - merged IW-071 PR #38 (placement registry: app/web home banner, featured provider; image size, slots, price per day set by finance, on/off). Category/search/product placements with those modules',
 'FR-ADS-02': 'Partial - merged IW-071 PR #38 (campaign name, image, headline/body en/si/ta, https link, district targeting, dates, price, invoice). Role/category targeting with IW-024',
 'FR-ADS-03': 'Partial - merged IW-071 PR #38 (draft/submitted/approved-awaiting payment/paid then scheduled/active/paused/ended, rejected with message, cancelled; publisher review, staff emergency pause). Edit-future-version later',
 'FR-ADS-04': 'Partial - merged IW-071 PR #38 (fixed-duration sponsorship, slots reserved under a row lock so a place is never oversold). CPM/CPC disabled (REV3-04)',
 'FR-ADS-05': 'Partial - merged IW-071 PR #38 (every served advert carries sponsored=true; district targeting only; no identity data); app label merged IW-071m PR #39; website label in review IW-050',
 'FR-ADS-06': 'Partial - merged IW-071 PR #38 (impressions/clicks deduplicated per viewer/day with hashed keys purged after 7 days, rate-limited). Spend/budget with CPM/CPC later',
 'FR-ADS-07': 'Partial - merged IW-071 PR #38 (admin review queue, preview in en/si/ta with image, approve/reject/pause, linked invoice). Export report with IW-077',
 'FR-ADS-08': 'Partial - merged IW-071 PR #38 (no ad SDK; advertiser images re-drawn as JPEG by the server; text without markup; https links only)',
 'REV3-03': 'Partial - merged IW-071 PR #38 (campaign and payment status separate; live only after approval AND verified payment, or a free campaign approved by a different finance person - DB CHECK)',
 'FR-PAY-01': 'Partial - owner decision 2026-12-07: Sri Lankan methods only (bank transfer, cash deposit, LankaQR), switchable per app/website, in review IW-072; no card gateway (PayPal/KOKO/PayHere declined); Google Play billing review if in-app digital sales start',
 'MOB-R06': 'Partial - invoices, payments, receipts and billing details in the app in review IW-074m; subscriptions/credits history with IW-070',
 'FR-PAY-05': 'Partial - in review IW-074 (unique invoice/receipt/credit note numbers, seller identity snapshot, line items, tax when enabled, LKR, status; corrections by credit note)',
 'FR-PAY-06': 'Partial - in review IW-074 (bank-transfer check against statement, second approval at threshold, duplicate reference blocked, automatic ledger posting); gateway settlement reconciliation with IW-072',
 'REV-C06': 'Partial - in review IW-073 (posted income/expense totals by range and category, net operational income, CSV); gateway/store fees, refunds, accrued/settled with IW-072/074',
 'REV-C07': 'Partial - in review IW-073 (maker-checker above the approval amount, append-only ledger, reversal-only corrections, audit); pricing/commission changes with IW-070',
 'FR-COM-08': 'Partial - support tickets merged PR #31/#32; notifications PR #45; help articles (FAQ, audience customer/provider) in review IW-047',
 'PRIV-04': 'Partial - in review IW-018 (approval-controlled retention periods = OD-17 provisional defaults, daily job with dry run, legal holds with reason/review date, account anonymisation; audit-log anonymisation design and backup expiry pending; legal review before production)',
 'PRIV-03': 'Partial - merged IW-018 PR #25 (deletion with re-auth, recovery, sole-owner guard); in review IW-018b (access/export/correction/objection requests with re-auth, one open per type, privacy desk take/complete/reject with step-up, audited, reply shown to the person; marketing withdrawal via consent). Automated data export file pending',
 'PRIV-01': 'Partial - in review IW-018b (purpose-specific marketing consent, off by default, append-only history with source/locale, has() check for senders). Data inventory/lawful basis per field and versioned privacy notice pending (IW-028, counsel)',
 'MOB-C04': 'Partial - app account deletion + cancel (IW-018 PR #25); privacy centre with marketing switches and privacy requests in review IW-018b. Public web deletion route, export status file, location/notification preference controls pending',
 'MOB-C03': 'Partial - in review IW-028 (versioned terms/privacy/community/ads/refunds/cookies shown in the chosen language with English fallback note; acceptance of the exact version + language recorded after sign-in on app and website; marketing consent separate, IW-018b). Wording needs owner + lawyer (OD-01)',
 'LEG-07': 'Partial - in review IW-028 (admin legal CMS: type, en/si/ta, version, draft by one staff member, publish by another (DB CHECK), published texts frozen by DB trigger, old version retired, acceptance per user/version/locale/channel). Effective-time scheduling, audience per document and reviewer sign-off field later',
 'SAFE3-03': 'Partial - deletion with identity recheck, holds (IW-018); export/correction requests and purpose consent in review IW-018b. Public web deletion route, data inventory, vendor agreements, breach response pending',
 'GEO-01': 'Partial - in review IW-023 (9 provinces + 25 districts, ISO codes, en/si/ta names, admin-controlled open districts, public endpoint; towns/base location/radius with provider profiles)',
 'CFG-04': 'Partial - in review IW-027 (section library, order, per-mode audience, language, date window, in-app destinations, preview; district/frequency after IW-023; category/featured data after IW-024/030)',
 'BRAND-01': 'Partial - in review IW-027 (colour tokens light/dark; logos/fonts need public media storage)',
 'BRAND-02': 'Partial - in review IW-027 (hex validation, WCAG AA contrast refusal, fixed status colours, preview of both modes light/dark at 360 px; file/SVG checks with logo upload later)',
 'BRAND-03': 'Partial - in review IW-027 (theme uses versioned draft/approval/schedule/immutable/rollback flow from IW-021)',
 'BRAND-04': 'Partial - in review IW-021/027 (/config typed tokens, version, ETag, schema version; app caches last valid, bundled defaults)',
 'MOB-C02': 'Partial - in review IW-027 (renders announcements, banners, text, quick buttons and colours; skips unknown types; no URLs or code; logo/fonts later)',
 'CFG-05': 'Partial - in review IW-026 (per-module switches per mode + min app version, server-enforced on new activity only, obligations kept, audited approval flow); region/cohort targeting after IW-023',
 'SUR-02': 'Partial - one Flutter app with Customer/Provider modes confirmed (OD-23, ADR-017); sign-in, language, business screens, config in review/merged; mode switcher IW-061a',
 'P3-02': 'Planned - navigation per ADR-017 (five UX5-02 slots, mode-specific content; P-1 owner confirmation); provider workspace adapts to enabled roles (IW-061a/063)',
 'CFG-01': 'Partial - in review IW-021 (typed registry in code, bounds, unknown keys/markup refused, versioned; editor + approver recorded)',
 'CFG-07': 'Partial - in review IW-021 (draft, diff vs live, maker-checker approval, scheduled publish, immutable versions, rollback as new version, audit, ETag cache invalidation)',
 'CFG3-01': 'Partial - in review IW-021 (versioned typed registry with schema version and effective dates; role/region scopes and home sections IW-026/027)',
 'MOB-C01': 'Partial - in review IW-021 (app loads /config at start and on resume with ETag, caches last valid, bundled defaults; theme/content IW-027)',
 'MOB-C05': 'Partial - in review IW-021 (forced update from server minimum version, maintenance notice with retry; native icon/name not remote)',
 'ADM5-01': 'Partial - in review IW-021 (one versioned config for app and web via /config; sections/catalogue/forms editors IW-024..027)',
 'FR-ADM-06': 'Partial - in review IW-020 (all staff roles mapped to permissions, deny by default, role changes two-person)',
 'CFG3-04': 'Partial - in review IW-020 (maker-checker framework: no self-approval incl. super admin, DB CHECKs, re-validated apply); draft/preview/schedule/rollback per editor in IW-021+',
 'CFG3-05': 'Partial - in review IW-020 (permission matrix from 07 §3 implemented and route-enforced; security admin cannot grant self)',
 'SEC-05': 'Partial - in review IW-016 (signed user-bound upload/download links, type allowlist + magic bytes, image re-encode strips EXIF, unsafe PDF refusal, quarantine, scanner adapter fail-closed, never executed); real malware scanner blocked by OD-12',
 'ARC-04': 'Partial - IW-016 private disk + expiring signed links, DB metadata only (S3-compatible storage only after owner approval, C-03); DB-backed queue/cache in use; polling/push with IW-034/040',
 'TECH3-03': 'Partial - in review PR #5/#11 (error envelope, request ID, UTC, UUID, Idempotency-Key middleware); applied per endpoint as built',
 'API-07': 'Implemented - in review PR #11 (Idempotency-Key: replay, reuse 409, in-progress 409, 24h expiry, per user); applied to creates as they are built',
 'API-06': 'Partial - in review PR #5 (errors, request ID, 401/403/404/405/409/422/429); cursor pagination pending',
 'SEC-03': 'Partial - in review PR #5 (security headers, CSP for API, HSTS flag); CSRF/web CSP with web screens',
 'INF-02': 'Partial - in review PR #5 (ironworks:preflight command); host run pending OD-03',
 'NFR-05': 'Partial - in review PR #5 (/health); monitoring pending',
 'ARC-03': 'Partial - in review PR #5/#7 (modular Domain layout); outbox/queue pending IW-034',
 'INT-01': 'Implemented - in review PR #7 (actor context middleware, membership checks)',
 'ER-01': 'Implemented - in review PR #7 (single-owner CHECK constraint)',
 'FR-ID-02': 'Partial - in review PR #7/#8/#11 (accounts, business creation API + app screen PR #12, display name); onboarding name screen pending',
 'FR-ID-03': 'Partial - merged (role activation PR #7/#11/#12); in review IW-061a: switch profile + Customer/Provider mode without new login, provider route guard (ADR-017)',
 'FR-ID-04': 'Partial - in review PR #7/#11 (members, invitations by phone without account creation, last-owner rule, API; app screens PR #12); portal screens pending',
 'FR-ID-05': 'Partial - merged pending_verification state (PR #7); in review IW-017 (cases draft/submitted/under_review/more_info/approved/rejected/suspended, approval activates the role, rejection keeps it pending, expiry returns it to pending for re-verification, approval validity is an admin setting) merged PR #27; app screen in review IW-017m',
 'FR-ID-06': 'Partial - in review IW-017 (private documents by kind: NIC front/back, BR, authorisation, qualification; only scanned files; public shows checked scope + date, never documents) merged PR #27; app upload screen in review IW-017m',
 'TRUST5-01': 'Partial - in review IW-017 (verification scope + last-checked date per role in /me; no blanket trusted badge). Public provider profile projection pending',
 'FR-ID-08': 'Partial - in review PR #7/#8 (suspended read/appeal vs block new actions)',
 'P3-01': 'Partial - merged to main PR #7 (one account, multiple actors/roles); Customer/Provider modes over these actors confirmed (OD-23, ADR-017)',
 'PRIV-02': 'Partial - in review PR #7/#8 (phone, BR, push token encrypted; hashed lookups)',
 'SEC-02': 'Partial - in review PR #7/#8 (deny-by-default actor access, route auth contract test)',
 'FR-ID-01': 'Partial - in review PR #8, CI green + owner Windows QA PASSED 2026-12-06 (110/110 tests @6f8076c; language, E.164, OTP, limits, same account); app screens in review PR #9; real SMS provider blocked by OD-10',
 'SEC-01': 'Partial - in review PR #8, owner Windows QA PASSED 2026-12-06 @6f8076c (hashed OTP, 15-min access, rotating refresh with reuse detection, revoke) + IW-014 (staff password + TOTP MFA, recovery codes, step-up, lockout, idle/absolute timeouts)',
 'SUR-03': 'Partial - in review IW-014 (admin host, separate staff guard, MFA, sign-in pages en/si/ta); console work areas IW-020+',
 'SEC-06': 'Partial - in review PR #8, owner Windows QA PASSED 2026-12-06 (OTP per-number/per-address/daily limits, anti-enumeration); bot controls pending',
 'SEC-07': 'Partial - in review IW-015 (append-only hash-chained audit trail, DB triggers, daily verify + alert, redaction of logs and audit metadata incl. NIC/phone/OTP/tokens); audit of payments/exports/data-viewer reads with those tickets',
 'TRUST5-04': 'Partial - merged audit trail (IW-015), private files with scan + signed links (IW-016); in review IW-017 case-bound viewer (only the reviewer holding the case, only while under review, step-up for decisions, every view audited, no-store/sandboxed stream). Encrypted-at-rest storage for files pending host (OD-03)',
 'SAFE3-01': 'Partial - in review PR #8 (OTP/session threats) + IW-014 (admin takeover T-22); other threats pending',
 'FR-ID-07': 'Partial - deletion request + recovery in review IW-018; merged + owner Windows QA PASSED 2026-12-06 (sessions list/revoke, language, logout); blocked users list/unblock IW-095 (backend); phone change, deletion pending',
 'API-01': 'Partial - in review PR #8 (/auth/otp/request|verify, /refresh, /logout, /me); /actors endpoints pending',
 'ADD-14': 'Adopted - in review PR #6/#9',
 'SUR-02': 'Partial - in review PR #9/#10 (Flutter Android app: language, sign-in, home shell; CI analyze/test/APK green); feature screens pending',
 'UX5-01': 'Partial - in review PR #9 (language before sign-up, two journeys shown; journeys not built yet)',
 'UX5-02': 'Partial - merged PR #9 (single bottom bar); per-mode content + visible mode switch per ADR-017 (IW-061a, P-1 owner confirmation)',
 'LOC-01': 'Partial - in review PR #5/#9 (en/si/ta API errors and app strings; si/ta drafts need fluent review)',
 'SEC-08': 'Partial - in review PR #9 (tokens in OS secure storage, no cloud backup, cleartext only in debug); pinning/root checks pending',
 'UX-07': 'Partial - in review PR #9 (loading/error/offline states on sign-in screens)',
}

rows = []
for i in order:
    p = prefix(i)
    mod, typ, rel, pri, tix, at = P[p]
    o = O.get(i, {})
    text = res[i]['text']
    tag = res[i]['tag']
    if tag: rel = tag
    text = re.sub(r'\s+', ' ', text)
    summary = text if len(text) <= 260 else text[:257].rsplit(' ', 1)[0] + '...'
    status = o.get('status', 'Planned (not implemented)')
    if i in PROGRESS:
        status = PROGRESS[i]
    if i in OWNER_DECISION and 'status' not in o:
        status = 'Planned; owner decision required (see 02)'
    rows.append({
        'ID': i,
        'Source': source(p),
        'Module': o.get('module', mod),
        'Type': typ,
        'Summary (from spec; see source for full text)': summary,
        'Priority': o.get('priority', pri),
        'Release': o.get('release', rel),
        'Tickets / dependencies': o.get('tickets', tix),
        'Acceptance test group': at,
        'Related / deduplicated IDs': ';'.join(sorted(related.get(i, []))),
        'Status': status,
        'Notes / precedence': o.get('notes', ''),
    })

# Addendum rows (docs/IMPLEMENTATION_ADDENDUM.md)
ADD = [
 ('ADD-01','Precedence: addendum > V5 > V4 > V3 > V2','Governance','IW-001','Adopted'),
 ('ADD-02','Owner delegated technical decisions to Claude; business/legal/price/brand/spend stay with owner','Governance','IW-001','Adopted'),
 ('ADD-03','PWA/TWA proposal - not adopted; superseded by ADD-14','Mobile delivery','IW-006','Superseded'),
 ('ADD-04','Exclusive Hosting only authorized host; PostgreSQL target; VPS only after failed gate + owner approval','Hosting','IW-004;IW-008','Adopted'),
 ('ADD-05','One bottom navigation for every mode (resolves C-01)','UX','IW-009;IW-061','Adopted'),
 ('ADD-06','Private disk outside web root, 5-min signed URLs, quarantine until scanned','Files','IW-016','Adopted'),
 ('ADD-07','No third-party ad SDK in R1','Advertising','IW-071','Adopted'),
 ('ADD-08','Pilot scope: families A-F enabled, G-K seeded disabled; 2-3 owner-chosen districts','Release','IW-024;IW-114','Adopted - owner to confirm'),
 ('ADD-09','Solo-owner workflow; IW-001..003 merged to start main; independent reviewer still required','Process','IW-001','Adopted'),
 ('ADD-10','PHP dependencies resolved from official GitHub sources; composer.lock committed; CI verifies','Supply chain','IW-005','Adopted'),
 ('ADD-11','Machine translation null provider until OD-07','Translation','IW-044','Adopted'),
 ('ADD-12','Specification text copy in docs/','Governance','IW-001','Adopted'),
 ('ADD-14','Mobile = Flutter Android app (iOS later) + Laravel; Claude writes code, CI tests, owner runs on device','Mobile delivery','IW-006;IW-060..066','Adopted (OD-22)'),
 ('ADD-13','Admin/portal UI in Blade + light JS; no SPA; no Filament in R1','Architecture','IW-020;IW-051','Adopted'),
]
for i,summ,mod,tix,st in ADD:
    st = PROGRESS.get(i, st)
    rows.append({'ID': i, 'Source': 'Implementation Addendum', 'Module': mod, 'Type': 'Decision',
      'Summary (from spec; see source for full text)': summ, 'Priority': 'Must', 'Release': 'R0',
      'Tickets / dependencies': tix, 'Acceptance test group': 'AT-GOV', 'Related / deduplicated IDs': '',
      'Status': st, 'Notes / precedence': 'Takes precedence over V5 (ADD-01).'})

# Master Requirements Expansion (owner, 2026-12-07; ADD-28). Gap assessment: docs/planning/14.
PROGRESS.update({
 'BOP-03': 'Partial - merged PR #31 + app in review IW-043m (tickets, references, attachments, conversation, reopen, rating, business-hours SLA, queues, escalation, internal notes, case-bound attachments); app screens IW-043m next; FAQ/knowledge base IW-047; notifications IW-035',
 'BOP-07': 'Partial - finance settings merged PR #30; ledger in review IW-073 (categories, append-only entries with DB trigger, reversals, maker-checker, totals, CSV); invoices/payments IW-074; PDF/XLSX reports IW-056/077',
 'BOP-05': 'Partial - merged IW-071 PR #38 (placements with prices, self-service campaigns, artwork approval, activation only after approval and verified payment or approved free campaign, invoices, pause, dedup stats, sponsored labels). Renewals, product/warehouse ad types, inquiries later; app screens in review IW-071m',
 'BOP-08': 'Partial - merged PR #34 (gap-free numbers, billing profiles, snapshots, immutable documents, receipts, credit notes, email, printable copy, admin pages); app screens in review IW-074m; production needs OD-01/OD-26',
})
BOP = [
 ('BOP-01','Architecture','One Flutter app (Customer + Service Provider Mode), one website, one admin, one Laravel backend, one PostgreSQL DB, shared auth/security, en/si/ta; owner runs daily operations without a developer','IW-001;IW-021;IW-061a','SUR-01;SUR-02;ADM5-01','Done - foundation merged (ADR-001..017, OD-22/23)'),
 ('BOP-02','Governance','Gap assessment against SRS, ADRs, RTM, addendum, tracker, decisions, schema, API, PRs','IW-001','','Done - docs/planning/14'),
 ('BOP-03','Support','Support centre: tickets with reference numbers, categories, priority/status, attachments, assignment/escalation, internal notes, conversation, near-real-time chat, history, reopen, SLA, notifications, CSAT, FAQ/knowledge base, complaints, suggestions/bug reports, analytics, business hours','IW-043;IW-047;IW-035','FR-COM-08;FR-TRU-03;OD-18','Planned - IW-043 expanded, IW-047 new (gap: doc 14 s.2)'),
 ('BOP-04','Configuration / CMS','Central CMS + remote config: home, banners, ad placements, categories, locations, pages, FAQ, blog/news, contact, navigation, onboarding, translations, SEO, policy versions, flags, maintenance, min version, scheduled publish, draft/publish, preview, history, rollback, cache invalidation; website and app placements','IW-021;IW-022;IW-024;IW-026;IW-027;IW-028;IW-029','FR-ADM-05;CFG-01;ADM5-01;MOB-C01','Partial - registry, flags, maintenance, min version, home, theme, districts merged; pages/blog/banners/SEO/onboarding IW-029 new'),
 ('BOP-05','Advertising','Ad platform: banners, sponsored/featured profiles and listings, product/supplier/warehouse ads, packages, district/category targeting, schedule, inventory, pricing, artwork approval, expiry, renewal, pause, invoices, advertiser dashboard, impressions/clicks/inquiries, invalid traffic, sponsored labels; activation only after approval and verified payment or approved free campaign','IW-071;IW-074','FR-ADS-01..08;REV3-02..04;MOB-R03;MOB-R04;ADD-07','Planned - IW-071 (+ payment-before-activation rule)'),
 ('BOP-06','Subscriptions','Plans: free/paid, monthly/annual, individual/business, entitlements, limits, promo prices, trials, discount codes, upgrade/downgrade, renew/cancel, expiry notices, grace, history, failed payments, revenue/churn; server-side enforcement; no hardcoded prices/tax','IW-070;IW-075','REV-C01..07;FR-REV-01..08;MOB-R01;MOB-R02;OD-16','Planned - IW-070; promotions IW-075 new'),
 ('BOP-07','Finance','Platform finance: income/expense categories, revenue, payments, pending, bank-transfer verification, gateway adapters, reconciliation, balances, invoices, receipts, credit notes, refunds, discounts, tax settings, adjustments, reports, cash flow, net income, exports, finance permissions, approval thresholds, audit; decimal, append-only ledger; reversal-only corrections; webhook verification and idempotency; no custody/escrow/wallets/payouts','IW-073;IW-074;IW-072;IW-100','FR-PAY-01..08;REV-C06;REV3-06;FIN-*','Planned - IW-073 ledger new, IW-074 billing new; gateways sandbox IW-072'),
 ('BOP-08','Billing','Invoices: unique numbering, configurable legal entity, billing profiles, itemised lines, tax, discount, payment references, due dates, statuses, PDF, email, in-app, receipts, credit notes, refunds, resend/download, audit history; separate from provider quotations','IW-074','FR-PAY-05;OD-01;OD-26','Planned - IW-074 new; production needs OD-01/OD-26'),
 ('BOP-09','Admin operations','Admin management of customers, providers, contractors, businesses, suppliers, warehouse owners, profiles, memberships, verification, status, subscriptions, ads, activity, payments, complaints, reviews, tickets, suspensions/appeals, deletion and export requests, sessions; role-scoped, minimised, logged; never passwords/OTP/tokens/private chats','IW-055;IW-057;IW-017;IW-018','FR-ADM-02;ADM-UI05;PRIV-03','Partial - verification, deletion, privacy requests, legal holds merged; 360 view IW-057 new'),
 ('BOP-10','Configuration / admin RBAC','Staff roles incl. Operations, Advertising, Marketing, Auditor; custom roles, onboarding/offboarding, mandatory MFA, least privilege, activity history, queues, sensitive approvals, finance segregation, session revocation, audit; no privilege escalation or cross-business access','IW-014;IW-020;IW-058','FR-ADM-06;CFG3-05;SUR-03','Partial - MFA, step-up, role matrix, maker-checker, audit merged; custom/new roles IW-058 new'),
 ('BOP-11','Messaging / notifications / support','Push/email/SMS/in-app via adapters; segmentation by district, category, mode, plan; scheduled multilingual campaigns; delivery monitoring; performance; preferences; consent; unsubscribe; rate limits; budgets; transactional vs marketing separation','IW-035;IW-076;IW-018','FR-COM-05..07;PRIV-01;OD-10;OD-24','Partial - marketing consent per channel merged (IW-018b); campaigns IW-076 new'),
 ('BOP-12','Reviews / cases / disputes','Trust & safety: fake profile/scam reports, duplicate detection, blocking, listing/review moderation, complaint escalation, disputes, evidence, appeals, history, suspicious activity alerts, transparent verification without guarantees','IW-041;IW-042;IW-045;IW-017','FR-TRU-01..08;TRUST5-01..05','Partial - verification with scope/date merged; rest planned'),
 ('BOP-13','Admin operations','Analytics: growth, DAU/MAU, districts, categories, provider activity, requirements, quotes, conversions, ads, revenue, expenses, subscriptions, churn, support, moderation, fraud, app performance, API errors; defined metrics, observed vs estimated, privacy-preserving','IW-056;IW-077','FR-ADM-01;FR-ADM-08;ADM5-03;ADM-UI01','Planned - IW-056; metric dictionary IW-077 new'),
 ('BOP-14','Operations','Ops controls (health, DB, jobs, queues, storage, email/SMS delivery, errors, crashes, backups, restore tests, security alerts, audit verify, maintenance, flags, retention, cleanup, environment, incidents; secrets outside CMS) + admin UX (dashboard, role navigation, global search, filters, export, queues, notifications, alerts, states, accessibility, no placeholder menus) + per-module engineering/testing rules','IW-015;IW-018;IW-026;IW-110;IW-120;IW-121','OPS-01..04;LA-05;ADM-UI01..06;QA-*','Partial - audit verify, retention, maintenance, flags, security alerts merged; status page/incidents/search IW-121 new'),
]
for i,mod,summ,tix,rel,st in BOP:
    rows.append({'ID': i, 'Source': 'Master Requirements Expansion 2026-12-07', 'Module': mod, 'Type': 'Functional+Operational',
      'Summary (from spec; see source for full text)': summ, 'Priority': 'Must', 'Release': 'R1 (live billing gated)',
      'Tickets / dependencies': tix, 'Acceptance test group': 'AT-BOP (doc 14 s.10)', 'Related / deduplicated IDs': rel,
      'Status': PROGRESS.get(i, st), 'Notes / precedence': 'Adopted by ADD-28; does not reduce earlier requirements.'})

with open(OUT, 'w', newline='', encoding='utf-8-sig') as f:
    w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
    w.writeheader(); w.writerows(rows)
print(len(rows), 'rows written')
