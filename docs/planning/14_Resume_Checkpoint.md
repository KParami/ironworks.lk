# Resume checkpoint (read this first after a usage break)

Updated: 2026-12-13. Keep this short; update it in every PR.

## Where we are
- `main` has everything merged up to the labour module (PR #54–#56), dependency updates (#57), PHP 8.4 / PHPUnit 13 (#58). Property part 1 backend merged (#61, ADD-58); security deps #62. App merged (#63, ADD-59). Website merged (#64, ADD-60). Lease backend merged (#65, ADD-61); app merged (#66, ADD-63); website merged (#67, ADD-64). Employment backend merged (#68, ADD-65); app merged (#69, ADD-66); website merged (#70, ADD-67). Report/Block backend merged (#71, ADD-68); app merged (#72, ADD-69); website merged (#73, ADD-70). Report/Block part 2 backend+website merged (#74, ADD-71); app merged (#75, ADD-72). Property search part 2 backend+website merged (#76, ADD-73); app merged (#77, ADD-74). Materials RFQ backend merged (#78, ADD-75); app merged (#79, ADD-76); website merged (#80, ADD-77). Labour part 2 backend merged (#81, ADD-78); app merged (#82, ADD-79); website merged (#83, ADD-80). Labour part 3 backend merged (#84, ADD-81); app merged (#85, ADD-82); website merged (#86, ADD-83). Materials part 3 merged (#87 ADD-84, #88 ADD-85). Materials compare merged (#89, ADD-86); SEO merged (#90, ADD-87). Push (#91, ADD-88) and Notify.lk adapter (#92, ADD-89) merged, both off. SMS/email channels IW-106 (ADD-90) and app screen IW-106m (ADD-91) in review; then design pass; then materials/labour part 2. Map view needs a tile-provider decision; photos need OD-12, then Report/Block. PHP stays 8.4 (ADD-62).
- Backend suite: 383 tests passing in CI (PHP 8.4). Claude's workspace has only PHP 8.3, so after the Symfony 8 update backend tests run in CI only. Flutter: CI green incl. APK build. No device testing by Claude.
- All business modules ship **switched off**; staff switch them on in the admin (two staff for maker-checker).
- Ticket status: `docs/planning/13_Progress_Tracker.md`. Decisions: `docs/IMPLEMENTATION_ADDENDUM.md` (last: ADD-78).

## Owner decisions (2026-12-08)
- Build the remaining modules first ("structure"), **visual design last**. Logo draft: `docs/brand/` (temporary).
- PHP 8.4 minimum is fine.
- CI optimisation plan (A–F) and the self-hosted runner were **proposed, not approved** — do not change workflows or settings without written approval.
- Payments: bank transfer, cash deposit, LankaQR only.

## Next tickets, in order
Owner 2026-12-14: "වෙබ් එකෙත් අඩුපාඩු ඔක්කොම හදන්න" — complete the website (seller side) after the design canvas
(https://claude.ai/artifact/KPo9wg4BcAygW3EVJFTp46 — mobile, website home, admin dashboard, admin category order).
1. ~~IW-051a~~ merged (#95); IW-051a2 renamed to *My business* at `/my-business`, single profile opens directly (ADD-93).
2. ~~IW-051b services~~ merged (#97, ADD-94; seller-side report/block on web still to do) · ~~051c hardware~~ merged (#98) · ~~051d machine hire~~ merged (#99) · ~~051e labour~~ merged (#100) · ~~051f warehouse~~ merged (#101) · ~~051g employer~~ merged (#102) · ~~051h ads + billing~~ merged (#103) (ADD-100; advert picture and payment slip stay in the app).
3. IW-107 admin: category order (▲▼, family tiles, maker-checker) — owner asked if order can be set from the backend.
4. IW-050r website visual pass to match the canvas; then the Flutter design pass.
5. Later: web role onboarding/verification, deploy/backup scripts (no run without approval).

## How each ticket runs (unchanged)
Branch `feature/IW-0xx-name` → contract (OpenAPI) → migration with `down()` → domain service → thin controllers → en/si/ta strings
→ tests (incl. negative authorization) → `php artisan test`, `vendor/bin/pint --test`, gitleaks → PR → CI green → merge → verify
`git diff <merge> <head>` is empty → update tracker, addendum, RTM and this file.

## Open owner items
Hosting (OD-03, PHP 8.4), SMS provider, Firebase, lawyer review of legal drafts, native si/ta review, company legal details,
two staff accounts, OD-14 (employment), counsel for lease, brand final (OD-04), GitHub Pro decision (branch protection is not available on the free private plan).
