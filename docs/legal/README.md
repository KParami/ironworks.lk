# Legal drafts — review before publishing (ADD-47)

**Status: DRAFT. Not legal advice. Not reviewed by a lawyer or by native Sinhala/Tamil speakers.**

Written by Claude on the owner's request (2026-12-07: "දැනට ලංකාවේ නීති අනුව draft දාගෙන යන්න, පස්සේ වෙනස් කරමු").
They describe how the system actually works today, so a lawyer can correct the legal wording without guessing the facts.

## Where the texts are
- `backend/database/data/legal/<kind>.<en|si|ta>.txt` — first line = title, rest = text (plain text).
  Kinds: `terms`, `privacy`, `community`, `ads`, `refunds`, `cookies`.
- `backend/database/data/help/faq_v1.json` — 8 help articles (en/si/ta).

## How to load them (server, once)
```
php artisan ironworks:content-drafts --staff=<content editor email>
```
Loads the six documents as **drafts** in that person's name and the help articles **hidden**. Nothing is published.
A **different** staff member with publish rights reviews each draft in Admin → Legal documents and publishes it.
Publishing is refused until Settings → Company has the legal name, registration number, address, email and phone (approved).

## Placeholders
`{{company.legal_name}}`, `{{company.trading_name}}`, `{{company.registration_no}}`, `{{company.address}}`, `{{company.email}}`,
`{{company.phone}}`, `{{support.email}}`, `{{retention.account_recovery_days}}`, `{{retention.audit_months}}`, `{{privacy.request_due_days}}`.
They are filled from approved Settings at publish time and frozen in that version.

## Laws the drafts were written against (checked 2026-12-07)
- Personal Data Protection Act No. 9 of 2022, as amended by Act No. 22 of 2025. Gazette 2498/16 (22 July 2026) brings Part I (processing),
  Part III (controller/processor obligations: DPO, breach notification, DPIA, processor contracts, cross-border) into operation on **1 January 2027**.
- Consumer Affairs Authority Act No. 9 of 2003 and CAA Direction No. 91 (Gazette 2332/15, 17 May 2023) on e-commerce entities and platform operators
  (clear terms and prices, honest reviews, opt-out of unsolicited messages, privacy statement, contact details, receipts, refund terms).
- Electronic Transactions Act No. 19 of 2006 (as amended) — electronic acceptance of terms.
- Online Safety Act No. 9 of 2024 and Computer Crimes Act No. 24 of 2007 — content and security (no specific clause drafted; lawyer to advise).

## Questions for the lawyer (owner decisions)
1. Legal entity name and registration (OD-01) — must be filled before publishing.
2. Is a Data Protection Officer required for us, and who? (PDPA Part III from 1 Jan 2027.)
3. Liability cap (Terms 12.3: fees paid in last 12 months) — acceptable?
4. Jurisdiction (Terms 13.3: courts of Sri Lanka) — name a specific court/district? Arbitration?
5. Refund rules (Payments & Refunds §3) — these are business choices; confirm or change.
6. Retention periods (OD-17) — accounting record period; audit log period.
7. Cross-border processing: which hosting/SMS/email providers, which countries (OD-03/OD-10)?
8. Do Advertising Rules need anything more under CAA Direction 91 or advertising standards?
9. Sinhala and Tamil: which language prevails if they differ? (Currently not stated.)

## Native-speaker review
The Sinhala and Tamil texts are Claude's translations. A native speaker (ideally a legal translator) must check them.
