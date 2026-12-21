import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/push.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/demo/demo_backend.dart';
import 'package:ironworks_app/main_demo.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// IW-144: the demo APK's offline backend.
Map<String, dynamic> _tiny() => {
      'en': {
        'actor': 'a1',
        'me': <String, dynamic>{},
        'fixtures': {
          '/requests/mine': {
            'status': 200,
            'body': {
              'data': [
                {'id': 'r1', 'title': 'Old gate', 'status': 'open', 'number': 'REQ-1', 'quote_count': 2},
              ],
            },
          },
          '/requests/r1': {
            'status': 200,
            'body': {'id': 'r1', 'title': 'Old gate', 'status': 'open', 'number': 'REQ-1', 'quotes': [{'id': 'q1'}]},
          },
          '/materials': {
            'status': 200,
            'body': {
              'data': [
                {'id': 'm1', 'name': 'Box bar'},
                {'id': 'm2', 'name': 'Cement bag'},
              ],
            },
          },
          '/rentals/x1': {
            'status': 200,
            'body': {'id': 'x1', 'rates': {'day': '2500.50'}, 'deposit': '10000.00'},
          },
        },
      },
    };

Future<http.Response> _send(http.Client c, String method, String path, [Map<String, Object?>? body]) {
  final uri = Uri.parse('https://demo.test/api/v1$path');
  final headers = {'Accept-Language': 'en', 'content-type': 'application/json'};
  return switch (method) {
    'GET' => c.get(uri, headers: headers),
    'PUT' => c.put(uri, headers: headers, body: jsonEncode(body ?? {})),
    _ => c.post(uri, headers: headers, body: jsonEncode(body ?? {})),
  };
}

Map<String, dynamic> _body(http.Response r) => jsonDecode(utf8.decode(r.bodyBytes)) as Map<String, dynamic>;

void main() {
  test('any phone number and code sign in; nothing is sent anywhere', () async {
    final c = DemoBackend(_tiny(), latency: Duration.zero).client();
    expect(_body(await _send(c, 'POST', '/auth/otp/request', {'phone': '+94700000001'}))['challenge_id'], startsWith('demo-'));
    expect(_body(await _send(c, 'POST', '/auth/otp/verify', {'code': '000000'}))['access_token'], 'demo-access');
  });

  test('a new job shows first in My requests and opens, with no quotes yet; cancel changes its status', () async {
    final c = DemoBackend(_tiny(), latency: Duration.zero).client();
    final created = _body(await _send(c, 'POST', '/requests', {'title': 'New sliding gate', 'description': 'Twelve feet, black'}));
    expect(created['title'], 'New sliding gate');
    expect(created['quotes'], isEmpty);
    expect(created['number'], startsWith('DEMO-'));
    final list = (_body(await _send(c, 'GET', '/requests/mine'))['data'] as List).cast<Map<String, dynamic>>();
    expect(list.map((e) => e['title']), ['New sliding gate', 'Old gate']);
    expect(list.first['quote_count'], 0);
    final id = created['id'] as String;
    expect(_body(await _send(c, 'GET', '/requests/$id'))['title'], 'New sliding gate');
    expect(_body(await _send(c, 'POST', '/requests/$id/cancel'))['status'], 'cancelled');
    expect(_body(await _send(c, 'GET', '/requests/$id'))['status'], 'cancelled');
  });

  test('Home activity numbers follow what was done in the session', () async {
    final c = DemoBackend(_tiny(), latency: Duration.zero).client();
    expect(_body(await _send(c, 'GET', '/me/summary'))['data']['requests_open'], 1);
    final created = _body(await _send(c, 'POST', '/requests', {'title': 'New gate'}));
    expect(_body(await _send(c, 'GET', '/me/summary'))['data']['requests_open'], 2);
    await _send(c, 'POST', '/requests/${created['id']}/cancel');
    expect(_body(await _send(c, 'GET', '/me/summary'))['data']['requests_open'], 1);
  });

  test('search words filter a list; unknown pages say not available', () async {
    final c = DemoBackend(_tiny(), latency: Duration.zero).client();
    final found = _body(await _send(c, 'GET', '/materials?q=cement&locale=en'))['data'] as List;
    expect(found.length, 1);
    expect((await _send(c, 'GET', '/nothing-here')).statusCode, 404);
  });

  test('rental total is worked out in cents, never with floats', () async {
    final c = DemoBackend(_tiny(), latency: Duration.zero).client();
    final p = _body(await _send(c, 'GET', '/rentals/x1/price?start=2026-12-24&end=2026-12-26&quantity=2'));
    expect(p['days'], 3);
    expect(p['rental_amount'], '15003.00');
    expect(p['deposit_amount'], '20000.00');
    expect((await _send(c, 'GET', '/rentals/x1/price?start=2026-12-26&end=2026-12-24&quantity=1')).statusCode, 422);
  });

  test('every demo person has data in English, Sinhala and Tamil, with no phone numbers or sign-in tokens', () {
    for (final p in demoPersonas) {
      final raw = File('demo/data/${p.file}.json').readAsStringSync();
      final data = jsonDecode(raw) as Map<String, dynamic>;
      expect(data.keys, containsAll(['en', 'si', 'ta']), reason: p.file);
      expect(RegExp(r'\+94\d{9}').hasMatch(raw), isFalse, reason: '${p.file}: full phone number');
      expect(raw.contains('iwa_') || raw.contains('iwr_'), isFalse, reason: '${p.file}: token');
    }
  });

  testWidgets('demo customer signs in with any number and lands on Home', (tester) async {
    SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
    final backend = DemoBackend(jsonDecode(File('demo/data/customer.json').readAsStringSync()) as Map<String, dynamic>, latency: Duration.zero,
        assets: (a) async => File(a).readAsBytesSync());
    final tokens = MemoryTokenStore();
    final api = ApiClient(baseUrl: 'https://demo.ironworks.invalid/api/v1', tokens: tokens, httpClient: backend.client());
    final state = await AppState.create(tokens: tokens, api: api, push: const NoPush());
    await tester.pumpWidget(IronworksApp(state: state));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('phone-field')), '0700000001');
    await tester.tap(find.byKey(const Key('send-code')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('otp-field')), '123456');
    await tester.tap(find.byKey(const Key('verify-code')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('customer-home')), findsOneWidget);
    expect(find.textContaining('Demo customer'), findsWidgets);
    // Your activity: the demo customer has open jobs and orders going on.
    expect(find.byKey(const Key('home-summary')), findsOneWidget);
    expect(find.byKey(const Key('sum-requests')), findsOneWidget);
    expect(find.byKey(const Key('sum-orders')), findsOneWidget);
  });
}
