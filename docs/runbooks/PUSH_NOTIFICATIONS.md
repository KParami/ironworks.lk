# Push notifications (IW-104)

**Status: built, switched off.** `IRONWORKS_PUSH_DRIVER=null` (default) sends nothing. Turning it on needs the owner's
written approval and a Firebase project (owner item "Firebase").

## What is sent
- One push per in-app notification, to the phones of the people who may see that profile's notifications
  (the person; for a business, active members allowed to view activity), only phones still signed in and seen in the
  last 90 days.
- The text is generic and in the phone's language (`lang/*/push.php`), e.g. "You have a new message." —
  never names, amounts, addresses or message text (lock screens are visible to others).
- Data: `kind`, `notification_id`, `actor_id` only. Read notifications are not pushed.
- A token the provider reports as unregistered is deleted. Sign-out stops pushes to that phone.

## Switching on (after approval) — owner steps, Claude helps
1. Create the Firebase project (owner's Google account). Add the Android app `lk.ironworks.app`.
2. Create a service-account key with the *Firebase Cloud Messaging API* role. Download the JSON **once**.
3. Put the JSON on the server **outside the web root and outside Git**, readable only by the PHP user, e.g.
   `/home/<user>/secrets/fcm.json` (`chmod 600`). Never email it, never commit it, never paste it into an AI prompt.
4. Server `.env`: `IRONWORKS_PUSH_DRIVER=fcm`, `IRONWORKS_FCM_PROJECT=<project id>`,
   `IRONWORKS_FCM_CREDENTIALS=/home/<user>/secrets/fcm.json`. If the file is missing or invalid the app refuses to
   start (fail closed) instead of silently not sending.
5. A queue worker must run (the same one that scans uploads), e.g. host cron every minute:
   `php artisan queue:work --stop-when-empty --max-time=50`.
6. The app side (Firebase Messaging in Flutter, permission prompt, `PUT /api/v1/me/push-token`) is added in a separate
   ticket once the project exists; until then no phone has a token.

## Firebase project — owner checklist (IW-008, IW-123)
Project chosen by the owner (2026-12-17): display name **ironworks mobile app**, project ID `real-engineering-pvt-ltd`,
project number `100430526516` (the project ID cannot be renamed; that is fine).
1. Project settings → **Your apps → Add app → Android**. Package name exactly **`lk.ironworks.app`** (the app's ID since
   IW-123). Nickname IRONWORKS.LK. You do **not** need to download `google-services.json` — the app reads four values instead.
2. From Project settings → General copy these four values into GitHub → repository **Settings → Secrets and variables →
   Actions → New repository secret** (never into a chat, a file or Git):
   - `FIREBASE_PROJECT_ID` = Project ID
   - `FIREBASE_SENDER_ID` = Project number
   - `FIREBASE_APP_ID` = the Android app's **App ID** (looks like `1:100430526516:android:...`)
   - `FIREBASE_API_KEY` = **Web API key** (shown on the same page)
   CI then builds the APK with push on. Without them the APK builds with push off.
3. Project settings → **Service accounts → Generate new private key** → `fcm.json` for the **server only**
   (`~/secrets/fcm.json`, `chmod 600`) and in the server `.env`: `IRONWORKS_PUSH_DRIVER=fcm`,
   `IRONWORKS_FCM_PROJECT=real-engineering-pvt-ltd`, `IRONWORKS_FCM_CREDENTIALS=/home/<user>/secrets/fcm.json`.
4. Check in the admin console → System → Launch settings: "Push notifications" shows *Ready*.

## Client test APK (IW-123)
Set the repository **variable** (not secret) `CLIENT_API_BASE_URL`, e.g. `https://staging.ironworks.lk/api/v1`. Every CI
run then also makes `ironworks-client-test-apk`: a smaller release build that talks to that server. It is signed with
the debug key — fine for testers, never for the Play Store.

## Check
- `php artisan test --filter=PushTest` (no network, fake adapter and a throwaway test key).
- After switching on: send yourself a message from a second test account; the phone shows the generic text.
