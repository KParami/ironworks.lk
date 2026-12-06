# 05 — ERD, Data Dictionary and Planned Constraints

Status: **Logical design for approval — not an executable schema.** Exact types/nullability are finalised in each ticket's migration and reviewed before merge (TECH3-05, DEC-05, ER-01…08, DATA-01…08, INT-01…06, TR5-05, WORK5-04).

Conventions for every table unless stated:
- `id uuid PK` (UUID v7), `created_at`, `updated_at timestamptz` (UTC). `version int` for optimistic locking where updates compete.
- Money `numeric(14,2)` + `currency char(3) default 'LKR'`. Quantities `numeric(14,3)`.
- Status columns are `text` with `CHECK (status IN (...))` — machine codes, never translated text (ER-07).
- Sensitivity: **P** public, **I** internal, **R** restricted (encrypted at rest at column level where marked 🔒, access audited).
- No unchecked polymorphic `(type,id)` pairs — references go through `activity_registry` (INT-03, ER-04).

## 1. Core R1 ERD

```mermaid
erDiagram
  users ||--o{ memberships : has
  organizations ||--o{ memberships : has
  users ||--o| actors : "personal actor"
  organizations ||--o| actors : "org actor"
  actors ||--o{ actor_roles : activates
  actor_roles ||--o{ verification_cases : "verified by"
  verification_cases ||--o{ verification_documents : contains
  users ||--o{ sessions : opens
  sessions ||--o{ refresh_tokens : rotates
  users ||--o{ devices : registers
  actors ||--o| provider_profiles : "provider mode"
  provider_profiles ||--o{ provider_services : offers
  categories ||--o{ provider_services : "classified as"
  categories ||--o{ categories : parent
  categories ||--o{ form_versions : uses
  provider_profiles ||--o{ service_areas : covers
  actors ||--o{ jobs : posts
  jobs ||--|| private_locations : "exact site (R)"
  jobs }o--|| towns : "public area"
  jobs }o--|| form_versions : "submitted with"
  jobs ||--o{ bids : receives
  bids ||--o{ bid_versions : "immutable versions"
  bid_versions ||--o{ cost_items : itemises
  jobs ||--o| awards : "one active"
  awards ||--|| agreements : snapshots
  agreements ||--|| projects : starts
  projects ||--o{ milestones : has
  activity_registry ||--o{ conversations : links
  conversations ||--o{ messages : contains
  activity_registry ||--o{ reviews : "eligible activity"
  activity_registry ||--o{ cases : "complaint/dispute"
  outbox_events ||--o{ notification_deliveries : fans_out
  actors ||--o{ alert_preferences : sets
  content_revisions ||--o{ content_translations : translated_to
```

## 2. Data dictionary by module

### 2.1 Identity & access (DATA-01, ER-01, ER-06, FR-ID-*)
| Table | Key columns | Constraints / indexes | Sens. |
|---|---|---|---|
| users | phone_e164 🔒(+hash for lookup), email (citext, nullable), preferred_locale, status | UNIQUE(phone_hash); status CHECK active/suspended/deleted_pending/deleted | R |
| otp_challenges | phone_hash, code_hash, purpose, expires_at, attempts, consumed_at | attempts ≤ 5; expires ≤ 5 min; single use (consumed_at) ; idx(phone_hash, created_at) | R |
| sessions | user_id, device_id, active_actor_id, revoked_at, last_seen_at | FK users | I |
| refresh_tokens | session_id, token_hash, family_id, replaced_by, used_at, expires_at | UNIQUE(token_hash); reuse of used token ⇒ revoke family | R |
| devices | user_id, platform, push_token 🔒, app_version, locale | UNIQUE(push_token_hash) | R |
| individual_profiles | user_id, display_name, photo_file_id | 1:1 users | I |
| organizations | legal_name, trading_name, business_type, br_number 🔒, website | | I/R |
| memberships | user_id, organization_id, org_role (owner/manager/quotation_staff/supervisor/delivery_staff), status | UNIQUE(user_id, organization_id); trigger/service: ≥1 active owner | I |
| actors | owner_type (individual/organization), user_id XOR organization_id | CHECK exactly one owner set (ER-01); UNIQUE per owner | I |
| actor_roles | actor_id, role (CUSTOMER, SERVICE_PROVIDER, TOOL_RENTAL_PROVIDER, LABOUR_PROVIDER, MATERIAL_SUPPLIER, PROPERTY_PROVIDER, ADVERTISER, EMPLOYER, WORKER), status | UNIQUE(actor_id, role) | I |
| staff_users | email, password_hash, mfa_secret 🔒, status | separate guard; never shares table with users | R |
| staff_roles / staff_permissions / staff_role_assignments | per CFG3-05 matrix | maker-checker flags per permission | I |
| verification_cases | actor_role_id, kind, state (draft/submitted/under_review/more_info/approved/rejected/suspended), scope, expires_at, reviewer_staff_id | state CHECK; idx(state, created_at) | R |
| verification_documents | case_id, file_id, doc_type | file private; no public serializer | R |

### 2.2 Catalogue, forms, geo (CAT-01…06, CFG-02/03, CFG3-02, GEO-01)
| Table | Key columns | Constraints | Sens. |
|---|---|---|---|
| categories | code (immutable, e.g. `A.01`), parent_id, family, enabled, sort_order, role_eligibility[], verification_level, alert_tags[] | UNIQUE(code); disabling never deletes | P |
| category_labels | category_id, locale, title, description, review_state | UNIQUE(category_id, locale) | P |
| category_synonyms | category_id, locale, term, normalized_term, kind (synonym/transliteration/alias) | UNIQUE(locale, normalized_term, category_id); trigram index | P |
| catalogue_imports | file_hash, preview_json, status, published_version | idempotent by file_hash | I |
| form_versions | form_key, version, schema_json (typed fields only), status, published_at | UNIQUE(form_key, version); published rows immutable | P |
| provinces / districts / towns | code, labels(en/si/ta), centroid_lat/lng (towns) | UNIQUE(code); FK chain | P |
| private_locations | lat, lng, address_text 🔒, accuracy_m, captured_at, owner_activity_id | lat ∈ [5.7, 10.1], lng ∈ [79.4, 82.1] CHECK (Sri Lanka bbox, configurable) | R |

### 2.3 Providers & discovery (FR-DIS-*, CAT-03)
provider_profiles(actor_id, bio, years, team_size, response_time_target, public_contact_opt_in), provider_services(provider_id, category_id, skill_level, price_basis CHECK fixed/starting/hourly/daily/per_unit/quote_only, price_amount, unit), service_areas(provider_id, district_id, base_town_id, radius_km CHECK in (5,10,25,50) or admin-allowed bounds), availability(provider_id, state, from, to), portfolio_items(provider_id, file_id, caption, moderation_state), saved_items(actor_id, item_activity_id), saved_searches(actor_id, module, filters_json, filters_version, locale, alerts_on).
Constraint: max primary + N additional services (config, FR-DIS-05) enforced in service layer + count check.

### 2.4 Requests, quotes, projects (DATA-02, ER-02, INT-02, CAT-04, FR-JOB/BID/PRJ)
| Table | Key columns | Constraints |
|---|---|---|
| jobs | customer_actor_id, kind (service_request/direct_rfq), category_id, form_version_id, answers_json (snapshot), title, description, source_locale, public_town_id, private_location_id, budget_basis, budget_min/max, scope (labour/material/both), closing_at, status (draft/submitted/held/published/paused/closed/awarded/cancelled/expired), eligibility_json | FK all; status CHECK; idx(status, category_id, public_town_id, closing_at) |
| job_invitations | job_id, provider_actor_id | UNIQUE(job_id, provider_actor_id) |
| inspections | job_id, provider_actor_id, proposed_at, fee, state | |
| bids | job_id, provider_actor_id, status | UNIQUE(job_id, provider_actor_id) (one bid thread per provider) |
| bid_versions | bid_id, version_no, type, scope_in/out, totals (server-computed), validity_until, status | UNIQUE(bid_id, version_no); immutable after submit (DB trigger blocks UPDATE) |
| cost_items | bid_version_id, line_no, description, qty, unit, rate, amount | amount = qty × rate checked in service + CHECK amount ≥ 0 |
| awards | job_id, bid_version_id, state, idempotency_key | **UNIQUE(job_id) WHERE state IN ('pending_provider','confirmed')** — exactly one active award |
| agreements | award_id, terms_snapshot_json, snapshot_hash | immutable (trigger) |
| projects | agreement_id, state, started_at | 1:1 agreement |
| milestones / progress_updates / change_requests / completions / payment_declarations | per FR-PRJ-01…04 | change_requests never mutate agreements |

### 2.5 Shared activity, messaging, trust (DATA-06, ER-04, FR-COM, FR-TRU, TRUST5)
| Table | Key columns | Constraints |
|---|---|---|
| activity_registry | id, kind (job/bid/project/property/inquiry/rental/assignment/order/support/dispute/employment_listing), + typed nullable FKs (job_id, project_id, …) | CHECK exactly one FK set and matches kind |
| conversations | activity_id (nullable for general inquiry), actor_a, actor_b | UNIQUE(activity_id, actor_a, actor_b); UNIQUE(general pair) |
| conversation_participants | conversation_id, actor_id, role, joined_at, left_at | |
| messages | conversation_id, sender_actor_id, kind, body, file_id, client_msg_id, edited_at | UNIQUE(conversation_id, client_msg_id) (no duplicate on retry) |
| message_receipts | message_id, actor_id, delivered_at, read_at | PK(message_id, actor_id) |
| blocks | blocker_actor_id, blocked_actor_id | UNIQUE pair |
| reports | reporter_actor_id, target_activity_id, reason, details | |
| reviews | activity_id, reviewer_actor_id, reviewee_actor_id, direction, overall, scores_json, status | UNIQUE(activity_id, reviewer_actor_id, direction); only if activity completed (service check) |
| cases / case_events / case_evidence | kind (complaint/dispute/safety/fraud/appeal), priority, state, assigned_staff_id, sla_due_at; evidence hash | evidence immutable; retention hold link |
| penalties, appeals | per FR-TRU-06/07 | appeal reviewer ≠ original officer (CHECK in service + test) |
| provenance_claims | subject_activity_id, claim_type, source (user_declared/document_checked/reviewed/platform), checked_at, expires_at | TRUST5-01 |

### 2.6 Notifications & geo alerts (GEO-02/03, CAT-05, WORK5-03)
outbox_events(id, aggregate, event_type, payload_json (no PII), created_at, processed_at, attempts) · alert_preferences(actor_id, category_id, radius_km, channels, quiet_start/end, digest, enabled) · notification_templates(key, locale, version, body) · notifications(actor_id, kind, activity_id, read_at) · notification_deliveries(event_id, actor_id, channel, state, attempts, **dedup_key UNIQUE**) · match_events(event_id, actor_id, factors_json).

### 2.7 Localization & translation (LOC-01/02, TR5-01…05)
locale_resources(key, locale, version, text, state draft/reviewed/published) UNIQUE(key, locale, version) · glossary_terms(term_key, locale, text, notes) · content_revisions(subject_activity_id, field, source_locale, source_hash, revision) · translation_jobs(revision_id, target_locale, engine, state pending/translated/reviewed/rejected/outdated/failed, attempts) UNIQUE(revision_id, target_locale) · content_translations(revision_id, target_locale, text, engine_version, translated_at, review_state) UNIQUE(revision_id, target_locale) · review_events(translation_id, staff_id, action, before/after). Source edit ⇒ new revision ⇒ old translations `outdated`.

### 2.8 Config, legal, privacy, audit (DATA-08, INT-06, CFG3-01/04, LEG-07, PRIV-*)
config_keys(key, type, bounds_json, default, sensitivity, owner_permission) · config_versions(version, state draft/validated/approved/scheduled/published/superseded, maker_staff_id, checker_staff_id, effective_at, diff_json) CHECK maker ≠ checker for sensitive · feature_flags · home_sections · theme_versions · policy_versions(type, locale, version, body_hash, effective_at, material_change) · consent_events(user_id, actor_id, policy_version_id, channel, accepted_at) · privacy_requests(user_id, kind access/correction/deletion/export, state) · retention_holds(subject, reason, expires_review_at) · audit_events(append-only: actor/staff, action, target, before_redacted, after_redacted, ip_hash, request_id, prev_hash for tamper chain) — no UPDATE/DELETE grants to app role · files(id, owner_actor_id, storage_key, mime, size, sha256, scan_state quarantined/clean/infected, visibility private/public_derivative, exif_stripped).

### 2.9 Revenue & ads — foundation (DATA-07, ER-05, REV-C*, REV3-*)
plans, plan_versions (immutable), plan_channel_skus(platform, sku), subscriptions(actor_id, plan_version_id, state), entitlements(actor_id, key, limit, source, valid_from/to), credit_ledger(actor_id, kind grant/purchase/consume/reversal/expiry, amount, idempotency_key UNIQUE, balance_after CHECK ≥ 0), advertisers(actor_id nullable, crm fields), ad_proposals(versioned), campaigns + campaign_versions(state per REV3-03), placements, campaign_inventory(placement_id, date range, capacity) with exclusive reservation constraint, ad_events(campaign_id, kind, dedup_key UNIQUE, valid), invoices/invoice_lines/credit_notes, payment_intents/payment_events(external_event_id UNIQUE).

### 2.10 R1b / R2 / R3 modules (summary — detailed in their tickets)
- **Property** (TECH3-05): properties, property_units, property_listing_versions, property_inquiries, property_viewings (no double-booking: EXCLUDE on unit+slot where exclusive), property_offer_versions (immutable), leases (**EXCLUDE USING gist (unit_id WITH =, tstzrange(start,end) WITH &&) WHERE state IN ('confirmed','active')**), lease_events.
- **Rental** (DATA-03): tools, inventory_units, availability_blocks, reservations (EXCLUDE overlap per unit), rentals, handovers, damage_claims, maintenance.
- **Labour** (DATA-04): workers (may lack login), worker_skills, assignments, assigned_workers (EXCLUDE overlap per worker), attendance (original timestamps kept), overtime, timesheets.
- **Materials** (DATA-05): products, variants, stock_locations, stock_movements (ledger), reservations, orders, deliveries (delivered qty ≤ ordered: CHECK + service).
- **Employment** (WORK5-04): employment_listings, applications (UNIQUE(listing_id, applicant_actor_id) WHERE state not in withdrawn/rejected), application_versions, interview_requests, offers, skill_preferences, match_events.
- **Payments R3**: settlements, fee_rules, accounting_ledger.

## 3. Planned constraint & test checklist (each becomes a migration test)
1. Actor has exactly one owner (CHECK). 2. Last organization owner cannot be removed (service + test). 3. One active award per job (partial UNIQUE). 4. Bid versions / agreements / offer versions immutable (trigger). 5. Lease, rental, worker, viewing non-overlap (EXCLUDE or lock fallback if `btree_gist` unavailable). 6. Credit balance never negative (CHECK + row lock). 7. Notification dedup (UNIQUE dedup_key). 8. Message retry dedup (UNIQUE client_msg_id). 9. Review uniqueness per activity/direction. 10. Translation uniqueness per revision/locale. 11. Webhook/external event uniqueness. 12. Audit table append-only (DB grants). 13. Coordinates inside Sri Lanka bounds. 14. Status values constrained (CHECK). 15. No orphan rows (FK `ON DELETE RESTRICT` by default; deletion via privacy workflow).
