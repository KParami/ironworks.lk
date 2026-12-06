# 11 — External Services: Setup, Cost and Approval Register

Status: **Nothing here is approved, purchased or connected.** Every row needs your written approval before an account is opened or a key is created (V5 brief: no unapproved purchases; REL5-04; DEC-03; PRIV-05).
Rule for all adapters: a **Fake/Null** implementation is used locally, in CI and until approval. Keys live only in server `.env` (never in the app, Git or AI prompts). Each adapter has timeouts, retries, circuit breaker, spend/quota cap and health monitoring (API-08).

Cost columns describe the **cost model** only. Prices change — get a written quote and record it here before approving (no fixed fee is claimed by this document).

| # | Service | Purpose / IDs | Needed from | Candidate options (to compare) | Cost model | Personal data sent | Setup steps (after approval) | Approval |
|---|---|---|---|---|---|---|---|---|
| X-01 | Hosting (current) | API, web, portal, admin, DB, queue (INF-01) | R0 staging | Exclusive Hosting Multi-Exclusive (authorized) | Existing plan | All app data (processor) | Preflight (doc 03); confirm data-centre country | ☐ OD-03 |
| X-02 | VPS / cloud (only if preflight fails) | INF-06 migration | Only if needed | To be quoted when needed | Monthly | All app data | Separate decision record | ☐ (not requested) |
| X-03 | Domain & DNS | ironworks.lk + subdomains (ARC-02) | R0 | Current registrar / LK domain registry | Annual | None | Confirm ownership in operator's name; add subdomain records | ☐ confirm owner |
| X-04 | TLS certificates | HTTPS everywhere (SEC-03) | R0 | Host Let's Encrypt | Usually included | None | Enable per subdomain; check auto-renew | ☐ |
| X-05 | SMS OTP | Login, phone change (FR-ID-01) | R1 staging (sandbox) | Sri Lankan SMS gateways and international providers with LK delivery | Per SMS + possible sender-ID fee | Phone number, OTP text | Sender ID registration; sandbox key; daily spend cap; LK-only numbers | ☐ OD-10 |
| X-06 | Push notifications | Alerts, messages (GEO-03, FR-COM-05) | R1 | Firebase Cloud Messaging (Android; APNs via FCM for iOS later) | Free tier typical — verify | Device token, generic title, opaque ID | Firebase project under company Google account; server key in `.env` only | ☐ |
| X-07 | Transactional email | Staff MFA recovery, receipts, notices | R1 | Host SMTP or an email API service | Free tier / per email | Email address, message | SPF/DKIM/DMARC records | ☐ |
| X-08 | Maps & geocoding | Optional map view, town lookup (GEO-01, UX5-03) | R1 (optional) | Google Maps Platform, OpenStreetMap-based tiles (licence/attribution), or no map in pilot | Per load / per request; free quotas vary | Coarse coordinates only | Restricted API keys (Android package + SHA-1); quota caps | ☐ OD-08 |
| X-09 | Geo boundary / town dataset | District/town taxonomy (GEO-01) | R1 | Government/open datasets with clear licence | Usually free; licence terms | None | Record licence + attribution | ☐ OD-08 |
| X-10 | Machine translation | Listing translation (TR5-02) | R1 (null provider first) | Major cloud translation APIs supporting si and ta | Per character | Public listing text only (never chat by default, never restricted fields) | Processor terms review: retention, training use, transfer; quota cap | ☐ OD-07 |
| X-11 | Malware scanning | Upload quarantine (SEC-05) | R1 before document uploads | Host ClamAV (if available) or scanning API | Free (ClamAV) / per scan | Uploaded files | Confirm with host; else vendor review | ☐ OD-12 |
| X-12 | Off-site backup storage | Encrypted backups (INF-05) | Pilot | S3-compatible object storage providers | Per GB-month | Encrypted dumps (unreadable without key) | Bucket private, lifecycle rules, key held by owner | ☐ OD-11 |
| X-13 | Private object storage (later) | Media at scale (ARC-04) | After pilot | S3-compatible providers | Per GB + egress | Private media | Only when disk storage insufficient | ☐ (later) |
| X-14 | Google Play Console | Android distribution (LA-03) | Closed test | Organization account (D-U-N-S) recommended | One-time registration fee (verify current amount on Google's page) | Developer identity | Create in operator's name; enable Play App Signing | ☐ OD-13 |
| X-15 | Google Play Billing | Digital entitlements on Android (FR-PAY-01, REV3-05) | Paid launch only | Play Billing Library | Service fee % per Play policy (verify) | Purchase tokens | Sandbox/licence testers; server verification | ☐ OD-16 (later) |
| X-16 | Payment gateway (physical services) | R3 physical payments (FR-PAY-02) | R3 | Licensed Sri Lankan payment gateways | Per transaction % + setup | Payment refs (no card data stored) | Merchant agreement, legal review | ☐ (R3) |
| X-17 | Apple Developer Program | iOS (later) | Post-Android | Organization membership | Annual fee (verify) | Developer identity | Needs D-U-N-S; macOS build path | ☐ (later) |
| X-18 | CI | GitHub Actions on private repo | R0 | GitHub (existing) | Free minutes quota for private repos, then paid — verify plan | Source code (no secrets/data) | Branch protection, secret scanning | ☐ |
| X-19 | Error monitoring / uptime | NFR-05 | Pilot | Self-hosted logs + uptime pinger, or a hosted service with PII scrubbing | Free tier / monthly | Error traces (scrubbed) | Data scrubbing rules before enabling | ☐ |
| X-20 | Design prototype | Clickable prototype (UX-*) | R0 | Figma (or similar) | Free tier / per editor | None (synthetic) | Company-owned workspace | ☐ |
| X-21 | Postman | API testing | R0 | Postman (company workspace) | Free tier / per user | Synthetic only | No production env in Postman | ☐ |
| X-22 | Penetration test / independent reviewer | LA-02, REL5-01 | Before public launch | Independent security firm or freelancer | Fixed quote | Staging access only | Scope + rules of engagement | ☐ OD-06 |
| X-23 | Legal counsel (SL) | PDPA, consumer, labour, property, tax (LEG-08) | Before pilot | Sri Lankan law firm | Quote | Policy drafts | Engagement letter | ☐ OD-01/17 |
| X-24 | Ad SDK (AdMob etc.) | MOB-R04 optional | **Not in R1** | — | — | Device/ad IDs | Blocked by FR-ADS-08 until review | ✖ not requested |
| X-25 | WhatsApp Business messaging | FR-COM-05 optional | Later | Official WhatsApp Business Platform via provider | Per conversation | Phone, message | Only with consent + authorized integration | ✖ not requested |

## Monthly operating budget worksheet (OD-19) — fill with real quotes
| Line | Assumption to set | Quote / estimate (LKR) |
|---|---|---|
| Hosting (current plan) | existing | |
| SMS OTP | logins/month × SMS price × retry factor | |
| Translation | new/edited listing characters × 2 target languages | |
| Maps | map loads/month (or 0 if list-only) | |
| Backup storage | GB × months retained | |
| Email | emails/month | |
| Monitoring | | |
| Support & moderation staff | hours × rate | |
| Reviewer / pentest (one-off) | | |
| Legal (one-off) | | |
| **Total** | | |
