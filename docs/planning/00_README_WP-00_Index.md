# IRONWORKS.LK — WP-00 Planning Package (index)

Prepared 2026-12-06 for the product owner. **Planning only — no application code, no deployment, no purchase.** Nothing here claims to be implemented, tested in production, legally compliant or store-approved.

## Sources used
| Source | Read? |
|---|---|
| `IRONWORKS_Final_Developer_Launch_v5_1.pdf` (71 pages: V5 + V4 + V3 + V2-Mobile + V2-Admin) | ✅ fully, IDs parsed by script |
| `docs/IRONWORKS_Final_Developer_Launch_v5.md` | ✅ created from the PDF (ADD-12) — the repository was empty |
| `CLAUDE.md` | ✅ created by Claude at the owner's request (the repository was empty) |
| `docs/IMPLEMENTATION_ADDENDUM.md` | ✅ created by Claude: ADD-01…13 record every change from V5 |
| Official release/policy pages (Laravel 13, Flutter 3.50, Exclusive Hosting plan, Google Play testing rule) | ✅ checked 2026-12-06 |

## Deliverables (your 11 items)
| # | Your request | File(s) |
|---|---|---|
| 1 | Traceability matrix (every retained ID + addendum IDs) | `01_Requirements_Traceability_Matrix.csv` + `.md` |
| 2 | Contradictions, risks, owner decisions | `02_Contradictions_Risks_Owner_Decisions.md` |
| 3 | Stack + hosting preflight (with commands and how to verify) | `03_Stack_Versions_and_Hosting_Preflight.md`, `../../tools/wp00/check-env.ps1` |
| 4 | Architecture + repository structure (+ ADR register) | `04_Architecture_and_Repository_Structure.md` |
| 5 | ERD, data dictionary, constraints | `05_ERD_Data_Dictionary_and_Constraints.md` |
| 6 | Versioned OpenAPI + Postman plan | `06_OpenAPI_Versioning_and_Postman_Plan.md`, `../api/openapi/ironworks-api-v1.yaml` |
| 7 | RBAC + threat model | `07_RBAC_Permission_Matrix_and_Threat_Model.md` |
| 8 | Screen inventory, service seeds, localization | `08_Screen_Inventory_Service_Seeds_Localization.md`, `seeds/service_categories_v1.csv`, `seeds/glossary_core_en_si_ta_DRAFT.csv` |
| 9 | Ordered tickets, release phases, acceptance tests | `09_Tickets_Release_Phases_Acceptance_Tests.md` |
| 10 | CI, staging, backup/rollback, Google Play testing, launch | `10_CI_Staging_Backup_Rollback_GooglePlay_Launch.md` |
| 11 | External API setup/cost/approval register | `11_External_API_Setup_Cost_Approval_Register.md` |
| + | Mobile delivery options A/B/C (owner decision OD-22) | `12_Mobile_Delivery_Options_A_B_C.md` |
| + | Progress tracker (updated in every PR) | `13_Progress_Tracker.md` |
| + | Business operations gap assessment — Master Requirements Expansion 2026-12-07 (BOP-01…14) | `14_Business_Operations_Gap_Assessment.md` |

## Putting this package into your repository (already done by Claude on 2026-12-06 — kept for reference) (you run these; each is explained)
Open VS Code → Terminal (PowerShell) in your local clone of `ironworks.lk`.

| Step | Command | What it does | How you verify |
|---|---|---|---|
| 1 | `git status` | Shows whether you have unsaved/uncommitted changes. | Should say "working tree clean". If not, commit or stash your own work first. |
| 2 | `git switch main` then `git pull` | Moves to the main branch and downloads the latest version from GitHub. | "Already up to date" or a list of updated files. |
| 3 | `git switch -c feature/IW-001-wp00-planning` | Creates a new branch just for this ticket (rule: one ticket per branch). | Bottom-left of VS Code shows the new branch name. |
| 4 | Unzip `ironworks-wp00-planning.zip` and copy its `docs` and `tools` folders into the repo root (merge folders; it adds files only and does **not** contain `CLAUDE.md` or the V5 spec, so nothing of yours is overwritten). | Adds the planning files. | `git status` lists only new files under `docs/planning`, `docs/api`, `tools/wp00`. If it shows *modified* files, stop and tell me. |
| 5 | `git add docs/planning docs/api tools/wp00` | Stages only these folders for the commit. | `git status` shows them in green. |
| 6 | `git commit -m "IW-001: WP-00 planning package (draft for owner approval)"` | Saves a snapshot locally. | `git log -1` shows the message. |
| 7 | `git push -u origin feature/IW-001-wp00-planning` | Uploads the branch to GitHub. | GitHub shows "Compare & pull request". |
| 8 | Open a Pull Request into `main`; do **not** merge until you have approved WP-00. | Lets you review every file in the browser. | PR page lists the files. |

## What I need from you to close WP-00
1. ~~Choose mobile option~~ — done: Option A, Flutter (ADD-14). Confirm or change ADD-08 (pilot scope).
2. Run `tools/wp00/check-env.ps1` and `flutter doctor -v`; send the outputs.
3. Send the hosting support ticket in doc 03 §3.2 and paste the reply.
4. Decide the blocking owner decisions (● in doc 02 §4) — at minimum OD-02, OD-03, OD-05.
5. Approve, or approve with changes, WP-00 (doc 02 §5).

Implementation (IW-002 onward) starts only after step 5.
