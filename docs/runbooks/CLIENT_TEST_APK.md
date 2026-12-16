# Sending a test APK to a client (IW-123)

The client's phone must reach **a server on the internet** — it cannot reach `php artisan serve` on your laptop.

## Best: staging server
After staging is up on Exclusive Hosting (`DEPLOY_EXCLUSIVE_HOSTING.md`), set the GitHub variable
`CLIENT_API_BASE_URL=https://staging.ironworks.lk/api/v1`. Each CI run then gives `ironworks-client-test-apk`
(Actions → run → Artifacts). Download it, unzip, send `app-release.apk` by Google Drive or WhatsApp.

## Quick, temporary: your laptop through a tunnel (demo data only)
1. `cd backend` → `php artisan serve --port=8000` (with `IRONWORKS_SMS_DRIVER=fake` and `IRONWORKS_TEST_OTP` set, demo data loaded).
2. In a second window: `cloudflared tunnel --url http://localhost:8000` (Cloudflare's free quick tunnel; install
   `cloudflared` first). It prints an address like `https://abc-def.trycloudflare.com`.
3. Build on the laptop:
   `cd mobile` → `flutter build apk --release --dart-define=API_BASE_URL=https://abc-def.trycloudflare.com/api/v1`
4. Send `mobile\build\app\outputs\flutter-apk\app-release.apk`. Tell the client a demo number (0700009010) and the test code.
5. Works only while the laptop, the server and the tunnel are running; the address changes every time → build again.
   Anyone with the APK can sign in with the demo numbers: use demo data only and stop the tunnel after the test.

The APK is signed with the debug key: testers must allow "install unknown apps". It is not for the Play Store.
