import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'config.dart';

/// Test builds only (debug APK): the address of the owner's laptop server, typed on the phone (IW-110a).
/// A release build never reads this setting — it always uses the address fixed at build time ([AppConfig.apiBaseUrl]).
class DevServer {
  const DevServer._();

  static const String prefsKey = 'dev_api_base_url';

  /// Shown and used only in debug builds.
  static bool get available => kDebugMode;

  static String baseUrl(SharedPreferences prefs) {
    if (!available) {
      return AppConfig.apiBaseUrl;
    }
    final saved = prefs.getString(prefsKey);
    return saved != null && isValid(saved) ? normalize(saved) : AppConfig.apiBaseUrl;
  }

  /// http(s)://host[:port]/…/api/v1 with no user name, query or fragment.
  static bool isValid(String value) {
    final uri = Uri.tryParse(value.trim());
    if (uri == null || (uri.scheme != 'http' && uri.scheme != 'https') || uri.host.isEmpty) {
      return false;
    }
    if (uri.userInfo.isNotEmpty || uri.hasQuery || uri.hasFragment) {
      return false;
    }
    return normalize(uri.path).endsWith('/api/v1');
  }

  static String normalize(String value) => value.trim().replaceAll(RegExp(r'/+$'), '');

  static Future<void> save(SharedPreferences prefs, String value) => prefs.setString(prefsKey, normalize(value));

  static Future<void> reset(SharedPreferences prefs) => prefs.remove(prefsKey);
}
