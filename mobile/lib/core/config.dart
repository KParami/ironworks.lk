/// Build-time settings. Change with --dart-define, never by editing code for a release.
///
/// Local emulator default: the Android emulator reaches your laptop's `php artisan serve`
/// at 10.0.2.2. For a real phone or staging, run for example:
///   flutter run --dart-define=API_BASE_URL=https://api-staging.ironworks.lk/api/v1
class AppConfig {
  const AppConfig._();

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  static const String appVersion = '0.1.0';

  static const List<String> supportedLocales = ['en', 'si', 'ta'];
}
