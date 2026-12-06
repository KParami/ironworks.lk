# IRONWORKS.LK

A trilingual (English / සිංහල / தமிழ்) Sri Lankan marketplace for ironwork, steel, construction, jobs, labour, materials, machinery and industrial spaces.

> **Status: R0 foundation.** Planning (WP-00) and repository bootstrap only. No feature is implemented, deployed or production-ready yet.

## Surfaces (one backend)
| Surface | Technology | Folder | Domain (planned) |
|---|---|---|---|
| API | Laravel 13 / PHP 8.4, PostgreSQL | `backend/` | api.ironworks.lk |
| Public website | Laravel server-rendered | `backend/` | ironworks.lk |
| Provider/business portal | Laravel server-rendered | `backend/` | portal.ironworks.lk |
| Admin console | Laravel server-rendered, staff MFA | `backend/` | admin.ironworks.lk |
| Mobile app | Flutter (Android first) | `mobile/` | Google Play |

## Where things are
- Requirements: `docs/IRONWORKS_Final_Developer_Launch_v5.md` and `docs/IMPLEMENTATION_ADDENDUM.md`
- AI working rules: `CLAUDE.md`
- WP-00 plan (traceability, architecture, ERD, API, security, screens, tickets, launch): `docs/planning/00_README_WP-00_Index.md`
- Architecture decisions: `docs/adr/`
- API contract: `docs/api/openapi/ironworks-api-v1.yaml`
- Runbooks (local setup, deploy, restore): `docs/runbooks/`

## Getting started (Windows)
Follow `docs/runbooks/IW-003_Local_Setup_Windows.md`.

## How work is done
One ticket per branch (`feature/IW-0xx-name`), Pull Request into `main`, CI must be green, owner reviews every diff. No secrets, real personal data or production credentials in Git or AI tools. No deployment without explicit owner approval. See `.github/pull_request_template.md`.

## Ownership
Source code, domains, signing keys, store, merchant and hosting accounts belong to the legal operator (to be confirmed — OD-01).
