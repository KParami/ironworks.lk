# ironworks_app

A new Flutter project.

## Getting Started

This project is a starting point for a Flutter application.

A few resources to get you started if this is your first Flutter project:

- [Learn Flutter](https://docs.flutter.dev/get-started/learn-flutter)
- [Write your first Flutter app](https://docs.flutter.dev/get-started/codelab)
- [Flutter learning resources](https://docs.flutter.dev/reference/learning-resources)

For help getting started with Flutter development, view the
[online documentation](https://docs.flutter.dev/), which offers tutorials,
samples, guidance on mobile development, and a full API reference.

## Put a test build on your phone (debug APK)

1. Laptop: `cd backend` then `php artisan serve --host=0.0.0.0 --port=8000` (keeps running; phone and laptop on the same Wi-Fi).
2. Find the laptop address: `ipconfig` → *IPv4 Address*, e.g. `192.168.1.20`.
3. Build: `cd mobile` then `flutter build apk --debug`; the file is `mobile\build\app\outputs\flutter-apk\app-debug.apk`. Copy it to the phone and open it (allow "install unknown apps" once).
4. In the app, on the sign-in screen tap **Test server address**, type `http://192.168.1.20:8000/api/v1`, save, close the app fully and open it again. (Debug builds only; a release build never shows this.)
5. Sign in with a test number `0700000001`–`0700009999` and the code from `IRONWORKS_TEST_OTP` in `backend/.env`.

## Illustrated icons

Pictures live in `tools/design/illustrations.py` (our own artwork). After changing them run
`python3 tools/design/render_app_illustrations.py` (needs `rsvg-convert`) and commit `mobile/assets/ill/`.
