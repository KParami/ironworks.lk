import 'dart:convert';
import 'dart:math';

import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

/// Demo APK only (IW-144): answers the app's API calls from data recorded on the laptop demo server, so a client
/// can try the whole app with no server and no internet. Only synthetic "Demo …" people and sample pictures.
/// Never used by the real app: only `lib/main_demo.dart` imports it, and the data ships only in the demo build.
///
/// Reading works from the recorded answers in the reader's language. Writing (post a job, order, book, ask, send a
/// message, accept, cancel…) is kept in memory for this session, so the next screen shows what the person just did.
class DemoBackend {
  DemoBackend(this._sets, {this.latency = const Duration(milliseconds: 220), Future<Uint8List> Function(String asset)? assets})
      : _assets = assets ?? _bundle;

  static Future<Uint8List> _bundle(String asset) async => (await rootBundle.load(asset)).buffer.asUint8List();

  final Future<Uint8List> Function(String asset) _assets;

  /// language code → {actor, me, fixtures: {key → {status, body | asset}}}
  final Map<String, dynamic> _sets;
  /// A short wait per call, so screens show their loading state as with a real server.
  final Duration latency;

  final Map<String, Map<String, dynamic>> _details = {}; // path → answer changed or created in this session
  final Map<String, List<Map<String, dynamic>>> _added = {}; // list path → new items, newest first
  final Random _random = Random();

  static Future<DemoBackend> load(String persona) async {
    final raw = await rootBundle.loadString('demo/data/$persona.json');
    return DemoBackend(jsonDecode(raw) as Map<String, dynamic>);
  }

  http.Client client() => MockClient(_handle);

  /// The business profile the recorded data belongs to (null: the person's own profile).
  String? actorFor(String lang) => ((_sets[lang] ?? _sets['en']) as Map<String, dynamic>)['actor'] as String?;

  Map<String, dynamic> _fixtures(String lang) =>
      ((_sets[lang] ?? _sets['en']) as Map<String, dynamic>)['fixtures'] as Map<String, dynamic>;

  Future<http.Response> _handle(http.Request req) async {
    if (latency > Duration.zero) {
      await Future<void>.delayed(latency);
    }
    final lang = (req.headers['Accept-Language'] ?? 'en').split(RegExp('[-_,;]')).first;
    final fx = _fixtures(lang);
    final path = req.url.path.replaceFirst(RegExp(r'^.*?/api/v1'), '');
    final query = Map<String, String>.of(req.url.queryParameters)
      ..remove('locale')
      ..remove('page');
    if (path.startsWith('/auth/')) {
      return _auth(path);
    }
    if (req.method == 'GET') {
      return _get(fx, path, query);
    }
    Object? body;
    try {
      body = req.body.isEmpty ? null : jsonDecode(req.body);
    } catch (_) {
      body = null;
    }
    return _write(fx, req.method, path, body is Map<String, dynamic> ? body : const {});
  }

  // ---- sign in: any phone number, any 6-digit code ----
  http.Response _auth(String path) => switch (path) {
        '/auth/otp/request' => _json({'challenge_id': 'demo-${_id()}', 'resend_after_seconds': 30}, 201),
        '/auth/otp/verify' || '/auth/refresh' => _json({'access_token': 'demo-access', 'refresh_token': 'demo-refresh', 'is_new_user': false}, 200),
        _ => _json(<String, dynamic>{}, 200),
      };

  // ---- reading ----
  Future<http.Response> _get(Map<String, dynamic> fx, String path, Map<String, String> query) async {
    if (_details.containsKey(path)) {
      return _json(_details[path]!, 200);
    }
    if (path == '/me/summary') {
      return _json({'data': _summary(fx)}, 200);
    }
    final price = RegExp(r'^/rentals/([^/]+)/price$').firstMatch(path);
    if (price != null) {
      return _rentalPrice(fx, price.group(1)!, query);
    }
    final hit = (fx[_key(path, query)] ?? fx[path]) as Map<String, dynamic>?;
    if (hit == null) {
      return _json({'error': {'code': 'not_found', 'message': 'Not available in the demo.'}}, 404);
    }
    if (hit['asset'] != null) {
      final bytes = await _assets(hit['asset'] as String);
      return http.Response.bytes(bytes, 200, headers: {'content-type': 'image/jpeg'});
    }
    final body = _copy(hit['body']);
    if (body is Map<String, dynamic> && body['data'] is List) {
      final list = (body['data'] as List).cast<Object?>();
      final added = _added[path];
      if (added != null) {
        list.insertAll(0, added.map(_copy));
      }
      // Changed items (accepted, cancelled…) show their new state in the list too.
      for (var i = 0; i < list.length; i++) {
        final item = list[i];
        if (item is Map<String, dynamic> && item['id'] is String) {
          final changed = _changedFor(item['id'] as String);
          if (changed != null) {
            list[i] = {...item, for (final k in const ['status', 'state']) if (changed.containsKey(k)) k: changed[k]};
          }
        }
      }
      final q = (query['q'] ?? '').trim().toLowerCase();
      if (q.isNotEmpty) {
        list.retainWhere((e) => jsonEncode(e).toLowerCase().contains(q));
      }
      body['data'] = list;
    }
    return _json(body as Object, hit['status'] as int);
  }

  /// Home "Your activity" numbers worked out from the lists, including what was done in this session (IW-148).
  Map<String, int> _summary(Map<String, dynamic> fx) {
    const done = {'completed', 'closed', 'cancelled', 'declined', 'expired', 'rejected', 'withdrawn', 'returned', 'ended', 'awarded', 'accepted'};
    List<Map<String, dynamic>> items(String list) {
      final data = ((fx[list] as Map<String, dynamic>?)?['body'] as Map<String, dynamic>?)?['data'];
      final all = <Map<String, dynamic>>[...?_added[list], if (data is List) ...data.whereType<Map<String, dynamic>>()];
      return [
        for (final i in all) {...i, if (i['id'] is String && _changedFor(i['id'] as String)?['status'] != null) 'status': _changedFor(i['id'] as String)!['status']},
      ];
    }

    int active(String list) => items(list).where((i) => !done.contains(i['status'])).length;
    final open = items('/requests/mine').where((i) => i['status'] == 'open').toList();
    final unread = ((fx['/notifications'] as Map<String, dynamic>?)?['body'] as Map<String, dynamic>?)?['unread'];
    return {
      'requests_open': open.length,
      'quotes_waiting': open.fold<int>(0, (n, i) => n + ((i['quote_count'] as num?)?.toInt() ?? 0)),
      'orders_active': active('/material-orders'),
      'bookings_active': active('/rental-bookings'),
      'inquiries_open': items('/me/property-inquiries').where((i) => const {'open', 'answered', 'details_requested'}.contains(i['status'])).length,
      'labour_open': items('/labour-requests').where((i) => i['status'] == 'open').length,
      'applications_active': active('/me/job-applications'),
      'unread': unread is num ? unread.toInt() : 0,
    };
  }

  Map<String, dynamic>? _changedFor(String id) {
    for (final e in _details.entries) {
      if (e.key.endsWith('/$id')) {
        return e.value;
      }
    }
    return null;
  }

  /// Rental total for the chosen days and quantity, in cents (money is never a float).
  http.Response _rentalPrice(Map<String, dynamic> fx, String itemId, Map<String, String> query) {
    final item = (fx['/rentals/$itemId'] as Map<String, dynamic>?)?['body'] as Map<String, dynamic>?;
    final start = DateTime.tryParse(query['start'] ?? '');
    final end = DateTime.tryParse(query['end'] ?? '');
    final qty = int.tryParse(query['quantity'] ?? '1') ?? 1;
    if (item == null || start == null || end == null || end.isBefore(start)) {
      return _json({'error': {'code': 'validation.failed', 'message': 'Please check the dates.'}}, 422);
    }
    final days = end.difference(start).inDays + 1;
    final day = _cents((item['rates'] as Map<String, dynamic>?)?['day'] as String?);
    final deposit = _cents(item['deposit'] as String?);
    return _json({
      'days': days,
      'unit_amount': _money(day * days),
      'rental_amount': _money(day * days * qty),
      'deposit_amount': _money(deposit * qty),
      'available_units': max(qty, 1),
    }, 200);
  }

  // ---- writing ----
  static const Map<String, String> _lists = {
    '/requests': '/requests/mine',
    '/labour-requests': '/labour-requests',
    '/material-rfqs': '/me/material-rfqs',
    '/ad-campaigns': '/ad-campaigns',
    '/support/tickets': '/support/tickets',
    '/privacy-requests': '/privacy-requests',
    '/me/material-products': '/me/material-products',
    '/me/rental-items': '/me/rental-items',
    '/me/property-listings': '/me/property-listings',
    '/me/vacancies': '/me/vacancies',
    '/me/labour-workers': '/me/labour-workers',
    '/me/saved-searches': '/me/saved-searches',
    '/verification-cases': '/verification-cases',
  };

  static final List<(RegExp, String)> _nested = [
    (RegExp(r'^/materials/[^/]+/orders$'), '/material-orders'),
    (RegExp(r'^/rentals/[^/]+/bookings$'), '/rental-bookings'),
    (RegExp(r'^/properties/[^/]+/inquiries$'), '/me/property-inquiries'),
    (RegExp(r'^/vacancies/[^/]+/apply$'), '/me/job-applications'),
    (RegExp(r'^/material-rfqs/[^/]+/quotes$'), '/me/material-quotes'),
  ];

  /// Where one item of a list is read: /requests/mine → /requests/{id}.
  static const Map<String, String> _detailBase = {
    '/requests/mine': '/requests',
    '/me/property-inquiries': '/property-inquiries',
    '/me/job-applications': '/job-applications',
    '/me/material-quotes': '/material-quotes',
  };

  static const Map<String, String> _statusAfter = {
    'cancel': 'cancelled',
    'withdraw': 'withdrawn',
    'accept': 'accepted',
    'decline': 'declined',
    'confirm': 'confirmed',
    'complete': 'completed',
    'finish': 'completed',
    'submit': 'pending_review',
    'publish': 'published',
    'close': 'closed',
    'received': 'received',
    'ready': 'ready',
    'dispatched': 'dispatched',
    'preparing': 'preparing',
  };

  http.Response _write(Map<String, dynamic> fx, String method, String path, Map<String, dynamic> body) {
    // A new message in a conversation.
    if (method == 'POST' && path.endsWith('/messages')) {
      final item = {
        ..._template(fx, path) ?? const <String, dynamic>{},
        'id': _id(),
        'body': body['body'] ?? body['message'] ?? body['text'] ?? '',
        'mine': true,
        'created_at': DateTime.now().toUtc().toIso8601String(),
      };
      (_added[path] ??= []).insert(0, item);
      return _json(item, 201);
    }
    // Something new: a job, an order, a booking, a question…
    String? list = method == 'POST' ? _lists[path] : null;
    if (method == 'POST' && list == null) {
      for (final (re, target) in _nested) {
        if (re.hasMatch(path)) {
          list = target;
        }
      }
    }
    if (list != null) {
      final created = _create(fx, list, body);
      return _json(created, 201);
    }
    // An action on one thing: /x/{id}/cancel, /quotes/{id}/accept, PUT /requests/{id}/quote …
    final segments = path.split('/')..removeWhere((s) => s.isEmpty);
    if (segments.length >= 3) {
      final action = segments.last;
      final base = '/${segments.sublist(0, segments.length - 1).join('/')}';
      final current = _details[base] ?? (fx[base] as Map<String, dynamic>?)?['body'];
      if (current is Map<String, dynamic>) {
        final next = {...current};
        final status = _statusAfter[action];
        if (status != null && next.containsKey('status')) {
          next['status'] = status;
        }
        _details[base] = next;
        return _json(next, 200);
      }
    }
    // Saving a form (PUT/PATCH) on a page that exists: keep the new values.
    final current = _details[path] ?? (fx[path] as Map<String, dynamic>?)?['body'];
    if ((method == 'PUT' || method == 'PATCH') && current is Map<String, dynamic>) {
      final next = {...current, for (final e in body.entries) if (e.value is String || e.value is num || e.value is bool) e.key: e.value};
      _details[path] = next;
      return _json(next, 200);
    }
    return _json(<String, dynamic>{'ok': true}, 200);
  }

  Map<String, dynamic> _create(Map<String, dynamic> fx, String list, Map<String, dynamic> body) {
    final first = _template(fx, list);
    final base = _detailBase[list] ?? list;
    final detail = first == null ? null : (fx['$base/${first['id']}'] as Map<String, dynamic>?)?['body'];
    final id = _id();
    final now = DateTime.now().toUtc().toIso8601String();
    Map<String, dynamic> fill(Map<String, dynamic> t) {
      final out = <String, dynamic>{..._copy(t) as Map<String, dynamic>};
      for (final e in body.entries) {
        if (e.value is String || e.value is num || e.value is bool) {
          out[e.key] = e.value;
        }
      }
      out['id'] = id;
      if (out.containsKey('number') || out.containsKey('reference')) {
        out[out.containsKey('number') ? 'number' : 'reference'] = 'DEMO-${id.substring(0, 6).toUpperCase()}';
      }
      out['created_at'] = now;
      for (final k in const ['quotes', 'messages', 'offers', 'history']) {
        if (out[k] is List) {
          out[k] = <Object?>[];
        }
      }
      for (final k in const ['quote_count', 'quotes_count', 'offer_count', 'unread']) {
        if (out[k] is num) {
          out[k] = 0;
        }
      }
      return out;
    }

    final listItem = first == null ? <String, dynamic>{'id': id, ...body, 'created_at': now} : fill(first);
    final full = detail is Map<String, dynamic> ? fill(detail) : listItem;
    (_added[list] ??= []).insert(0, listItem);
    _details['$base/$id'] = full;
    return full;
  }

  Map<String, dynamic>? _template(Map<String, dynamic> fx, String list) {
    final data = ((fx[list] as Map<String, dynamic>?)?['body'] as Map<String, dynamic>?)?['data'];
    if (data is List && data.isNotEmpty && data.first is Map<String, dynamic>) {
      return data.first as Map<String, dynamic>;
    }
    return null;
  }

  // ---- helpers ----
  static String _key(String path, Map<String, String> query) {
    if (query.isEmpty) {
      return path;
    }
    final keys = query.keys.toList()..sort();
    return '$path?${keys.map((k) => '$k=${query[k]}').join('&')}';
  }

  static Object? _copy(Object? v) => v == null ? null : jsonDecode(jsonEncode(v));

  static int _cents(String? v) {
    if (v == null || v.isEmpty) {
      return 0;
    }
    final parts = v.split('.');
    final whole = int.tryParse(parts[0]) ?? 0;
    final frac = parts.length > 1 ? int.tryParse(parts[1].padRight(2, '0').substring(0, 2)) ?? 0 : 0;
    return whole * 100 + frac;
  }

  static String _money(int cents) => '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';

  String _id() {
    String hex(int n) => List.generate(n, (_) => _random.nextInt(16).toRadixString(16)).join();
    return '${hex(8)}-${hex(4)}-7${hex(3)}-a${hex(3)}-${hex(12)}';
  }

  static http.Response _json(Object body, int status) =>
      http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});
}
