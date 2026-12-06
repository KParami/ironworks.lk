# 01 — Requirements Traceability Matrix (RTM) — read-me

The matrix itself is **`01_Requirements_Traceability_Matrix.csv`** (open in Excel or VS Code; UTF-8). One row per requirement ID. REL5-01 asks for a single matrix with no silent deletions.

## Coverage
- **345 retained IDs** from the V5 PDF (all of V5, V4, V3, V2-Mobile and V2-Admin), extracted automatically from the document text and cross-checked so every ID appears exactly once.
- V2-Mobile and V2-Admin share 63 IDs (BR, ARC, API, INT, SEC, PRIV, NFR, QA, OPS). They describe **one implementation** (V2 cover page), so they are one row each, with source "V2-Mobile + V2-Admin (shared)".
- **1 placeholder row `ADD-*`** for `docs/IMPLEMENTATION_ADDENDUM.md`. The repository could not be read, so addendum IDs are **blocked** until access is given. When the file is readable, its IDs are added as rows. Nothing is guessed.
- V3 test bundles (T-WH, T-GEO, T-LOC, T-CFG, T-REV, T-SAFE, T-INF, T-REL) are mapped to the acceptance test groups in doc 09 §4.

## Columns
| Column | Meaning |
|---|---|
| ID | Requirement ID exactly as in the spec |
| Source | V5 / V4 / V3 / V2-Mobile / V2-Admin / shared |
| Module | Owning backend/product module (doc 04 §2) |
| Type | Functional, NFR, Security, Compliance, Technical, Process/Gate, Business, Governance |
| Summary | The spec's own statement, shortened to ~260 characters. **The spec text stays authoritative.** |
| Priority | Must / Should / Gated / Info (illustrative) / Must (exclusion) |
| Release | R0, R1, R1b, R2, R3, pilot / scaled targets (REL5-02 order) |
| Tickets / dependencies | IW-0xx tickets in doc 09 |
| Acceptance test group | AT-xxx in doc 09 §4 |
| Related / deduplicated IDs | Overlapping IDs that are implemented **once** (111 rows have links) |
| Status | Planned (not implemented) · owner decision required · blocked |
| Notes / precedence | Where a later version overrides or extends an earlier ID |

## Precedence notes applied (V5 → V4 → V3 → V2)
- BR-02 / BR-06 release order → replaced by P3-04 and REL5-02 (property R1b, employment R2).
- FR-ID-03 roles → extended by P3-01 (PROPERTY_PROVIDER, ADVERTISER); V5 adds EMPLOYER/WORKER capabilities (WORK5).
- UX-02/UX-03 navigation → UX5-02 consistent bottom navigation (contradiction C-01 in doc 02).
- ARC-03, API-03, DATA-03 → extended by V3 property entities and endpoints (TECH3-04/05).
- INT-05 `/v1` = `/api/v1`.
- NFR-01/02/04 apply to scaled launch; pilot uses INF-04/05.
- MOB-R04 AdMob blocked by FR-ADS-08 until review.

## Status at the end of WP-00
Every row is **Planned (not implemented)**, except WP-00 (this package, awaiting your approval) and the addendum placeholder (blocked). No row is marked done. Status changes only with evidence from a merged ticket.

## How you verify
1. Open the CSV in Excel → Data → Filter. Filter **Source = V5**: you should see 30 rows (SUR, UX5, TR5, TRUST5, WORK5, ADM5, REL5).
2. Search any ID from the PDF (Ctrl+F), e.g. `WH-06` → Release R2, ticket IW-090.
3. Filter **Status** to see the 24 rows waiting for your decisions (cross-referenced to doc 02 §4).
