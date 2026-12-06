# 12 — Mobile delivery options: A (Flutter) vs B (PWA + Play TWA) vs C (PWA first, then Flutter)

Status: **Decided 2026-12-06 — owner chose Option A (ADD-14).** Kept as the decision record. Prepared 2026-12-06 at the owner's request ("do not replace Flutter with PWA yet; compare A, B, C against all approved requirements").
Requirement IDs: SUR-01…05, UX5-01…04, TR5-01…05, TRUST5-01…05, WORK5-03, GEO-01…04, LOC-01/02, SEC-01…08, PRIV-*, MOB-R01…06, REV3-05, FR-PAY-01, NFR-03/06/07, LA-03, ADD-03.

**Rule applied:** no approved business, security or functional requirement may be removed or reduced. An option is only acceptable if every requirement still has a delivery path.

## 1. What is the same in all three options
These are decided by the **Laravel backend**, which is identical in A, B and C:
- All business rules, permissions, verification, privacy, audit, moderation, translation pipeline, location matching, alert dedup/quiet hours, billing verification and ledgers (server is the only authority — INT-01…06).
- The public website (SUR-01), provider portal (SUR-04) and admin console (SUR-03) are **web** in every option.
- Exclusive Hosting runs the backend the same way in every option; the phone app is never hosted there.
- Location alerts are **server-side matching** against the provider's chosen service areas (GEO-02, WORK5-03). No option needs continuous background GPS — the spec forbids it in R1 (GEO-01).

So the choice only affects **how the phone experience (SUR-02) is built** and therefore cost, store/billing path, iOS path and some UX qualities.

## 2. Requirement-by-requirement comparison

Rating: ● strong · ◐ adequate with known limits · ○ weak / extra work

| Criterion | A — Flutter + Laravel | B — PWA + Play TWA + Laravel | C — PWA first, Flutter later |
|---|---|---|---|
| **Exclusive Hosting** | ● API only on host | ● Same host serves web + PWA; nothing extra | ● Same as B, then A |
| **Solo-developer build effort (R1)** | ○ Three UIs: public web + portal (web, required anyway) **plus** the Flutter app; second language (Dart), Android toolchain, signing | ● One UI codebase (responsive web) reused by website, portal and app | ● As B for R1 (+ small discipline cost: every app action also exposed and contract-tested in `/api/v1`, which SUR-05 requires anyway) |
| **Maintenance** | ○ Every customer/provider feature changes in web **and** Flutter; app updates need store review; Flutter SDK upgrades | ● One change, live immediately; TWA shell rarely changes | ● As B until Flutter starts, then as A |
| **Claude can build *and* test end-to-end** | ◐ Flutter SDK downloads are blocked in Claude's workspace; Flutter code is testable only through GitHub CI | ● PHP + PostgreSQL + headless Chromium all run in Claude's workspace | ● As B for R1 |
| **Google Play listing** | ● Normal native app | ◐ Allowed; must give a real app experience (Play judges webview apps under spam / minimum-functionality rules). Our own site + accounts + push + offline drafts should qualify, but rejection risk is higher than native | ◐ As B, then ● |
| **Subscription / digital billing (MOB-R01…06, REV3-05)** | ● Play Billing via mature plugins | ◐ Play Billing works in a TWA through the Digital Goods API + Payment Request API (Chrome 101+); less common, fewer examples | ◐ As B; live billing is **off at R1 anyway** (flag), so the risk lands only when paid plans launch — a trigger to start Flutter if needed |
| **iOS / App Store** | ◐ Flutter builds iOS, but needs macOS or a cloud build service, Apple Developer account, real-iPhone QA | ○ iPhone users get the web app; push only after "Add to Home Screen"; a plain web wrapper is generally not accepted in the App Store | ● iPhone uses web app first; App Store via the Flutter app later — same as A at that point |
| **Location-based job alerts + push** | ● FCM native; most reliable delivery and opt-in | ◐ Android: web push via the TWA works well and appears as app notifications; iOS: only for home-screen web apps | ◐ → ● |
| **Camera, document uploads (NIC/BR, photos)** | ● Full camera control, image compression before upload | ● Camera/file picker via browser; compression in JS; same server-side quarantine/scan/EXIF strip | ● |
| **Offline (drafts, retry — UX5-02, UX-05)** | ● Local DB, background retry | ◐ Service worker + IndexedDB drafts; background sync on Android Chrome only | ◐ → ● |
| **Sinhala / Tamil / English** | ● ARB files + bundled Noto fonts; **second copy of every string** | ● One set of Laravel strings shared by web and app; Noto fonts | ● (strings later exported to ARB) |
| **Automatic translation (TR5)** | ● Server-side — identical | ● identical | ● identical |
| **Security** | ● Tokens in OS secure storage; no XSS class of bugs in app; root/jailbreak signals (SEC-08) | ◐ Web risks (XSS, CSRF) apply to the app too — mitigated by Blade auto-escaping, strict CSP, HttpOnly/SameSite cookies, CSRF tokens; server authorization identical | ◐ → ● |
| **Privacy & identity verification** | ● | ● Same backend rules; same private storage | ● |
| **Low-end Android performance** | ◐ Smooth UI, but larger download/storage (Flutter engine) | ● Very small app; server-rendered pages load fast on slow data; depends on Chrome being installed/updated | ● |
| **UX quality / commercial feel** | ● Best native feel (gestures, transitions, map/list, chat) | ◐ Good if designed mobile-first; slightly less "native" | ◐ → ● |
| **Long-term scalability** | ● Backend scales independently; mobile client mature | ◐ Backend identical; web client fine for a marketplace, limited for advanced device features | ● |
| **Time to first pilot** | ○ Slowest | ● Fastest | ● Fastest |
| **Future migration cost** | none | ○ High if native is needed later and the API was not kept complete | ◐ Moderate: build Flutter UI against an already-proven API. Publish it as an **update of the same Play package** (same name + signing key) so users are not migrated manually; push subscriptions move from web push to FCM tokens; deep links already verified by Digital Asset Links |

## 3. Relative cost (planning estimate, not a quote; ±50 %)
Taking **backend + admin + public website + portal for R1 = 100 units** (needed in every option):

| | R1 extra for the phone experience | Later | Maintenance per new feature |
|---|---|---|---|
| A | +60 to +80 (Flutter app, second string set, store builds) | — | web **and** Flutter |
| B | +20 to +30 (mobile-first screens, service worker, TWA shell) | — (but native later costs ~A's figure plus rework) | web only |
| C | +25 to +35 (B + API completeness discipline) | +50 to +70 when Flutter starts (no rework of backend) | web only until Flutter, then both |

Money: the backend/web cost is the same; A adds Apple/Mac or cloud-build costs earlier if iOS is wanted; B/C defer them.

## 4. Does each option keep every approved requirement?
- **A:** yes, as written.
- **B:** **no** — SUR-02 names a Flutter Android/iOS app and LA-03 expects store apps on both platforms; B would replace them. Not acceptable under the owner's rule without a formal requirement change.
- **C:** yes — SUR-02 stays in scope and is **sequenced** (PWA/TWA covers Android first; Flutter delivers the native Android/iOS app later), like other modules sequenced by REL5-02. Every R1 function remains available on Android through the TWA.

## 5. Recommendation: **Option C**, with binding conditions
1. **SUR-02 is not removed.** Flutter app remains in the plan; ADD-03 is reworded to "sequencing", not "replacement".
2. **API-first from day one:** every action a phone user can take exists in `/api/v1` with OpenAPI + contract tests, using the same domain services as the web (SUR-05). CI fails if a mobile web route has no matching API operation.
3. **Same Play identity:** reserve the final package name (e.g. `lk.ironworks.app`), use Play App Signing from the first TWA upload, so the Flutter app later ships as an **update** of the same listing.
4. **Push through one adapter** that supports both web push and FCM device tokens, so switching clients does not touch alert logic.
5. **Start-Flutter triggers** (any one): App Store presence is required; Play rejects or restricts the TWA; paid subscriptions are approved and the TWA billing path fails acceptance tests; measured pilot data shows push opt-in/delivery, offline-draft loss, crash/ANR or low-end performance below the targets in docs/planning/10; owner decides commercial traction justifies it.
6. **Security parity:** strict CSP, HttpOnly/SameSite cookies, CSRF, no third-party scripts except the push adapter, tokens never in localStorage.

### Limitations of the recommendation
- iPhone users have a weaker experience (no App Store listing, push only after Add to Home Screen) until Flutter is built.
- TWA billing is less proven than native billing; if paid launch comes early, Flutter may need to start sooner.
- Some UX polish (complex gestures, offline-heavy flows) will be better in the later native app.
- Estimates are planning-level only.

## 6. Decision needed (OD-22)
☑ **A — Flutter now** (owner, in conversation, 2026-12-06: "Flutter App එක අපි හදමු") ☐ B ☐ C (Claude's recommendation, not chosen)

Mitigations carried over from the recommendation into Option A: API-first (every app action exists in `/api/v1` with contract tests), Play App Signing from the first upload, push through one adapter, and web screens kept responsive so phone users without the app can still use the website.
