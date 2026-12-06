# Approved toolchain versions

Local development (owner's laptop) and GitHub CI must use the **same** versions. Change a version only in a reviewed Pull Request that updates this file, the CI workflow and the project files together.

| Tool | Approved version | Where it is pinned | How to check locally |
|---|---|---|---|
| Flutter | **3.50.2** (stable) | `.github/workflows/mobile.yml` → `FLUTTER_VERSION` | `flutter --version` |
| Dart | **3.14.2** (bundled with Flutter 3.50.2) | `mobile/pubspec.yaml` → `environment.sdk: ^3.14.2` | `dart --version` |
| Android SDK platform | **36** (Play target level at time of writing — re-check before store upload) | Flutter template defaults / `mobile/android/app/build.gradle.kts` | Android Studio → SDK Manager |
| Java (Gradle builds) | **17** (Temurin in CI; Android Studio's bundled JDK locally) | `mobile.yml` → `setup-java` | `java -version` |
| PHP | **8.4** in CI (8.3 minimum) | `.github/workflows/backend.yml`, `backend/composer.json` (`php ^8.3`) | `php -v` |
| Laravel | **13.x** (locked 13.45.0) | `backend/composer.lock` | `php artisan --version` |
| PostgreSQL | **17** in CI (15+ required on hosting) | `backend.yml` service image | `psql --version` |
| Node.js | **24** LTS (tooling only, e.g. API lint) | `api-contract.yml` | `node -v` |
| GitHub Actions | `actions/checkout@v5`, `setup-java@v5`, `setup-node@v5` (Node 24 runtime) | workflows | — |

## History
- 2026-12-06: CI moved from Flutter 3.50.1 (Dart 3.14.0) to **3.50.2 (Dart 3.14.2)**. Root cause of the first mobile CI failure: the starter generated on the owner's laptop requires `sdk: ^3.14.2`; CI's older Dart could not resolve it. The SDK requirement was **not** lowered.
- 2026-12-06: `actions/checkout@v4` → `@v5` (v4 runs on the deprecated Node.js 20 runtime).
