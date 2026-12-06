import 'package:flutter/foundation.dart';

/// One configured Home section (CFG-04, MOB-C02). Parsed defensively: unknown types, unknown
/// actions and malformed fields are dropped, never interpreted. Nothing here can open a URL.
@immutable
class HomeSection {
  const HomeSection({
    required this.id,
    required this.type,
    required this.title,
    this.body = const {},
    this.style = 'info',
    this.action,
    this.actions = const [],
    this.startAt,
    this.endAt,
  });

  /// Types this build can show. category_grid / featured are understood but have no data yet.
  static const supportedTypes = {'announcement', 'banner', 'text', 'quick_actions'};

  /// Must match the server allowlist (HomeSections::ACTIONS).
  static const allowedActions = {
    'post_job', 'find_providers', 'find_jobs', 'become_provider', 'my_requests', 'my_quotes',
    'my_projects', 'verification', 'support', 'create_business', 'switch_mode',
  };

  final String id;
  final String type;
  final Map<String, String> title;
  final Map<String, String> body;
  final String style;
  final String? action;
  final List<String> actions;
  final DateTime? startAt;
  final DateTime? endAt;

  static HomeSection? tryParse(Object? raw) {
    if (raw is! Map<String, dynamic>) {
      return null;
    }
    final type = raw['type'];
    final id = raw['id'];
    if (type is! String || !supportedTypes.contains(type) || id is! String) {
      return null;
    }
    Map<String, String> text(Object? v) {
      final out = <String, String>{};
      if (v is Map<String, dynamic>) {
        v.forEach((k, x) {
          if ({'en', 'si', 'ta'}.contains(k) && x is String) {
            out[k] = x;
          }
        });
      }
      return out;
    }

    DateTime? date(Object? v) => v is String ? DateTime.tryParse(v)?.toUtc() : null;
    final action = raw['action'];
    final actions = raw['actions'] is List<dynamic>
        ? (raw['actions'] as List<dynamic>).whereType<String>().where(allowedActions.contains).toList()
        : const <String>[];
    if (type == 'quick_actions' && actions.isEmpty) {
      return null;
    }
    final style = raw['style'];
    return HomeSection(
      id: id,
      type: type,
      title: text(raw['title']),
      body: text(raw['body']),
      style: style is String && {'info', 'success', 'warning'}.contains(style) ? style : 'info',
      action: action is String && allowedActions.contains(action) ? action : null,
      actions: actions,
      startAt: date(raw['start_at']),
      endAt: date(raw['end_at']),
    );
  }

  static List<HomeSection> parseList(Object? raw) => raw is List<dynamic>
      ? raw.map(HomeSection.tryParse).whereType<HomeSection>().toList()
      : const <HomeSection>[];

  /// The server already filters by date; the app checks again because it shows cached config offline.
  bool visibleAt(DateTime now) =>
      (startAt == null || !now.toUtc().isBefore(startAt!)) && (endAt == null || now.toUtc().isBefore(endAt!));
}
