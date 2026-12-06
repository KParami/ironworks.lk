import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'config.dart';
import 'home_sections.dart';

/// Published settings from GET /config (MOB-C01, MOB-C05, BRAND-04).
/// Parsed defensively: unknown fields are ignored, wrong types fall back to safe defaults,
/// and nothing from the server is ever executed.
@immutable
class RemoteConfig {
  const RemoteConfig({
    required this.version,
    required this.minAndroid,
    required this.minIos,
    required this.maintenance,
    required this.maintenanceMessage,
    required this.announcement,
    required this.announcementText,
    required this.flags,
    required this.maxUploadMb,
    this.modules = const {},
    this.themeLight = const {},
    this.themeDark = const {},
    this.homeCustomer = const [],
    this.homeProvider = const [],
    this.openDistricts = const [],
  });

  /// Built-in fallback used before the first successful download (bundled defaults).
  static const RemoteConfig defaults = RemoteConfig(
    version: 0,
    minAndroid: '0.0.0',
    minIos: '0.0.0',
    maintenance: false,
    maintenanceMessage: {},
    announcement: false,
    announcementText: {},
    flags: {},
    maxUploadMb: 20,
  );

  final int version;
  final String minAndroid;
  final String minIos;
  final bool maintenance;
  final Map<String, String> maintenanceMessage;
  final bool announcement;
  final Map<String, String> announcementText;
  final Map<String, bool> flags;
  final int maxUploadMb;

  /// Per-module switches for each mode (IW-026): name → {customer, provider}.
  final Map<String, Map<String, bool>> modules;

  /// Colour tokens (#RRGGBB) from the published theme; empty = built-in palette.
  final Map<String, String> themeLight;
  final Map<String, String> themeDark;

  /// Configured Home sections per mode (IW-027).
  final List<HomeSection> homeCustomer;
  final List<HomeSection> homeProvider;

  /// District codes (ISO 3166-2:LK) where the marketplace is open (OD-05, admin-controlled).
  final List<String> openDistricts;

  static RemoteConfig? tryParse(Map<String, dynamic> json) {
    final version = json['version'];
    if (version is! int || version < 0) {
      return null; // not a config document
    }
    Map<String, dynamic> obj(Object? v) => v is Map<String, dynamic> ? v : const {};
    Map<String, String> text(Object? v) {
      final out = <String, String>{};
      obj(v).forEach((k, x) {
        if (AppConfig.supportedLocales.contains(k) && x is String) {
          out[k] = x;
        }
      });
      return out;
    }

    String ver(Object? v) => v is String && RegExp(r'^\d{1,3}\.\d{1,3}\.\d{1,4}$').hasMatch(v) ? v : '0.0.0';
    final flags = <String, bool>{};
    obj(json['flags']).forEach((k, v) {
      if (v is bool) {
        flags[k] = v;
      }
    });
    final minApp = obj(json['min_app_version']);
    final maintenance = obj(json['maintenance']);
    final announcement = obj(json['announcement']);
    final maxMb = obj(json['limits'])['max_upload_mb'];
    final modules = <String, Map<String, bool>>{};
    obj(json['modules']).forEach((name, v) {
      final m = obj(v);
      if (m['customer'] is bool && m['provider'] is bool) {
        modules[name] = {'customer': m['customer'] as bool, 'provider': m['provider'] as bool};
      }
    });
    Map<String, String> tokens(Object? v) {
      final out = <String, String>{};
      obj(v).forEach((k, x) {
        if (x is String && RegExp(r'^#[0-9A-Fa-f]{6}$').hasMatch(x)) {
          out[k] = x;
        }
      });
      return out;
    }

    final theme = obj(json['theme']);
    final home = obj(json['home']);
    return RemoteConfig(
      version: version,
      minAndroid: ver(minApp['android']),
      minIos: ver(minApp['ios']),
      maintenance: maintenance['enabled'] == true,
      maintenanceMessage: text(maintenance['message']),
      announcement: announcement['enabled'] == true,
      announcementText: text(announcement['text']),
      flags: flags,
      maxUploadMb: maxMb is int && maxMb > 0 && maxMb <= 20 ? maxMb : 20,
      modules: modules,
      themeLight: tokens(theme['light']),
      themeDark: tokens(theme['dark']),
      homeCustomer: HomeSection.parseList(home['customer'] ?? json['home_sections']),
      homeProvider: HomeSection.parseList(home['provider']),
      openDistricts: json['districts_open'] is List<dynamic>
          ? (json['districts_open'] as List<dynamic>).whereType<String>().where((c) => RegExp(r'^LK-\d{2}$').hasMatch(c)).toList()
          : const <String>[],
    );
  }

  /// Text in the chosen language, or English, or empty.
  static String pick(Map<String, String> text, String locale) {
    final own = text[locale] ?? '';
    return own.isNotEmpty ? own : (text['en'] ?? '');
  }

  /// True when this app build is older than the minimum the server accepts (forced update, MOB-C05).
  bool updateRequired(String appVersion, TargetPlatform platform) {
    final min = platform == TargetPlatform.iOS ? minIos : minAndroid;
    return compareVersions(appVersion, min) < 0;
  }

  /// Server permissions still apply: a flag only hides or shows; the API decides (MOB-C01).
  bool flag(String name, {bool fallback = false}) => flags[name] ?? fallback;

  /// Is [module] switched on for [mode] ('customer' | 'provider')? Unknown → [fallback].
  /// Display only: the server refuses new activity in a switched-off module anyway.
  bool moduleOn(String module, String mode, {bool fallback = true}) => modules[module]?[mode] ?? flags[module] ?? fallback;
}

int compareVersions(String a, String b) {
  List<int> parts(String v) => v.split('.').map((p) => int.tryParse(p) ?? 0).toList();
  final x = parts(a);
  final y = parts(b);
  for (var i = 0; i < 3; i++) {
    final l = i < x.length ? x[i] : 0;
    final r = i < y.length ? y[i] : 0;
    if (l != r) {
      return l < r ? -1 : 1;
    }
  }
  return 0;
}

/// Loads the last valid config from the phone, then revalidates with the server using its ETag.
class RemoteConfigRepository {
  RemoteConfigRepository({required this.api, required this.prefs});

  static const _bodyKey = 'iw_config_body';
  static const _etagKey = 'iw_config_etag';

  final ApiClient api;
  final SharedPreferences prefs;

  RemoteConfig cached() {
    final raw = prefs.getString(_bodyKey);
    if (raw == null) {
      return RemoteConfig.defaults;
    }
    try {
      final decoded = jsonDecode(raw);
      return decoded is Map<String, dynamic> ? (RemoteConfig.tryParse(decoded) ?? RemoteConfig.defaults) : RemoteConfig.defaults;
    } on FormatException {
      return RemoteConfig.defaults;
    }
  }

  /// Returns the fresh config, or the cached one when offline/invalid (never throws).
  Future<RemoteConfig> refresh() async {
    final current = cached();
    try {
      final hasBody = prefs.getString(_bodyKey) != null;
      final res = await api.getConditional('/config', etag: hasBody ? prefs.getString(_etagKey) : null);
      if (res.status == 304 || res.body == null) {
        return current;
      }
      final parsed = RemoteConfig.tryParse(res.body!);
      if (parsed == null) {
        return current; // invalid response: keep the last valid config
      }
      await prefs.setString(_bodyKey, jsonEncode(res.body));
      if (res.etag != null) {
        await prefs.setString(_etagKey, res.etag!);
      }
      return parsed;
    } on ApiException {
      return current;
    }
  }
}
