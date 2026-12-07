import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

const providerCard = {
  'id': 'p1', 'name': 'Perera Steel Works', 'bio': 'Gates since 2005.', 'bio_locale': 'en', 'years_experience': 19, 'team_size': 6,
  'base_district': {'code': 'LK-12', 'name': 'Gampaha'}, 'districts': [{'code': 'LK-11', 'name': 'Colombo'}, {'code': 'LK-12', 'name': 'Gampaha'}],
  'services': [
    {'category': 'C.12', 'title': 'Gates', 'price_basis': 'starting', 'price_amount': '45000.00', 'unit': null, 'note': null},
    {'category': 'B.03', 'title': 'Roof repair', 'price_basis': 'hourly', 'price_amount': '2500.50', 'unit': null, 'note': null},
  ],
  'verification': {'scope': ['identity'], 'checked_at': '2026-12-01T10:00:00Z'},
};

/// Follows docs/api/openapi: /categories, /providers, /geo/districts, /me/provider-profile….
class Backend {
  final List<String> calls = [];
  final Map<String, String?> auth = {};
  final List<Map<String, dynamic>> bodies = [];
  final List<String?> actorHeaders = [];
  Map<String, dynamic> own = {'profile': null, 'services': [], 'districts': [], 'listed': false, 'missing': ['profile']};

  MockClient client({bool provider = false}) => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        auth[key] = req.headers['Authorization'];
        if (req.url.path.contains('/me/provider-profile')) {
          actorHeaders.add(req.headers['X-Actor-Id']);
        }
        if (req.method == 'PUT') {
          bodies.add(jsonDecode(req.body) as Map<String, dynamic>);
        }
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 4}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': provider ? ['customer', 'provider'] : ['customer'],
                'provider_status': provider ? 'active' : 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [
              {'code': 'C', 'title': 'Residential metalwork', 'module': 'service_request', 'children': [{'code': 'C.12', 'title': 'Gates', 'module': 'service_request'}]},
              {'code': 'B', 'title': 'Roofing', 'module': 'service_request', 'children': [{'code': 'B.03', 'title': 'Roof repair', 'module': 'service_request'}]},
            ]}, 200);
          case 'GET /api/v1/providers':
            return jsonResponse({'data': [providerCard], 'meta': {'page': 1, 'last_page': 1, 'total': 1}}, 200);
          case 'GET /api/v1/providers/p1':
            return jsonResponse(providerCard, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [
              {'code': 'LK-1', 'name': {'en': 'Western'}, 'districts': [
                {'code': 'LK-11', 'name': {'en': 'Colombo', 'si': 'කොළඹ', 'ta': 'கொழும்பு'}, 'open': true},
                {'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true},
              ]},
            ]}, 200);
          case 'GET /api/v1/me/provider-profile':
            return jsonResponse(own, 200);
          case 'PUT /api/v1/me/provider-profile':
            final b = bodies.last;
            own = {...own, 'profile': {'id': 'p1', 'public_name': b['public_name'], 'bio': b['bio'], 'bio_locale': 'en', 'years_experience': b['years_experience'],
              'team_size': b['team_size'], 'base_district': b['base_district'], 'published': b['published'], 'hidden_reason': null}, 'missing': ['no_services', 'no_areas']};
            return jsonResponse(own, 200);
          case 'PUT /api/v1/me/provider-profile/services':
            final list = (bodies.last['services'] as List<dynamic>).cast<Map<String, dynamic>>();
            own = {...own, 'services': [for (final s in list) {...s, 'title': s['category'] == 'C.12' ? 'Gates' : 'Roof repair'}], 'missing': ['no_areas']};
            return jsonResponse(own, 200);
          case 'PUT /api/v1/me/provider-profile/areas':
            own = {...own, 'districts': bodies.last['districts'], 'missing': <String>[], 'listed': true};
            return jsonResponse(own, 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<void> start(WidgetTester tester, Backend b, {bool provider = false}) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en', if (provider) 'iw_actor': 'a1', if (provider) 'iw_mode': 'provider'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client(provider: provider)));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('customer finds providers for a service and opens a profile without phone numbers', (tester) async {
    final b = Backend();
    await start(tester, b);
    await bringIntoView(tester, const Key('services-link'));
    await tester.tap(find.byKey(const Key('services-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('family-C')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('category-C.12')));
    await tester.pumpAndSettle();
    expect(find.text('Perera Steel Works'), findsOneWidget);
    expect(find.textContaining('from LKR 45,000.00'), findsOneWidget);
    expect(find.textContaining('per hour'), findsNothing); // only the chosen service's price in the list
    await tester.tap(find.byKey(const Key('provider-p1')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Checked by our team'), findsOneWidget);
    expect(find.textContaining('LKR 2,500.50 per hour'), findsOneWidget);
    expect(find.textContaining('19 years of experience'), findsOneWidget);
    expect(find.textContaining('Phone numbers are not shown'), findsOneWidget);
    expect(b.auth['GET /api/v1/providers'], isNull);
    expect(b.auth['GET /api/v1/providers/p1'], isNull);
  });

  testWidgets('provider fills in the public profile, adds a priced service and districts', (tester) async {
    final b = Backend();
    await start(tester, b, provider: true);
    await bringIntoView(tester, const Key('provider-public-profile'));
    await tester.tap(find.byKey(const Key('provider-public-profile')));
    await tester.pumpAndSettle();
    expect(find.textContaining('add your details'), findsOneWidget, reason: 'status card says why the profile is not listed');
    expect(tester.widget<OutlinedButton>(find.byKey(const Key('pp-add-service'))).onPressed, isNull);

    await tester.enterText(find.byKey(const Key('pp-name')), 'Perera Steel Works');
    await tester.enterText(find.byKey(const Key('pp-years')), '19');
    await tester.ensureVisible(find.byKey(const Key('pp-published')));
    await tester.tap(find.byKey(const Key('pp-published')));
    await tester.ensureVisible(find.byKey(const Key('pp-save')));
    await tester.tap(find.byKey(const Key('pp-save')));
    await tester.pumpAndSettle();
    expect(b.bodies.last['public_name'], 'Perera Steel Works');
    expect(b.bodies.last['years_experience'], 19);
    expect(b.bodies.last['published'], true);

    await tester.ensureVisible(find.byKey(const Key('pp-add-service')));
    await tester.tap(find.byKey(const Key('pp-add-service')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('svc-done')));
    await tester.pumpAndSettle();
    expect(find.text('Choose a service'), findsWidgets); // must choose a service first
    await tester.tap(find.byKey(const Key('svc-category')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Residential metalwork › Gates').last);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('svc-basis')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Per hour').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('svc-amount')), 'abc');
    await tester.tap(find.byKey(const Key('svc-done')));
    await tester.pumpAndSettle();
    expect(find.text('Enter the price in LKR (numbers only).'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('svc-amount')), '2500');
    await tester.tap(find.byKey(const Key('svc-done')));
    await tester.pumpAndSettle();
    expect(b.bodies.last['services'], [
      {'category': 'C.12', 'price_basis': 'hourly', 'price_amount': '2500', 'unit': null, 'note': null},
    ]);
    expect(find.byKey(const Key('pp-service-C.12')), findsOneWidget);

    // Let the "Saved" message go away so it does not cover the buttons at the bottom.
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('pp-district-LK-11')));
    await tester.tap(find.byKey(const Key('pp-district-LK-11')));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('pp-save-areas')));
    await tester.tap(find.byKey(const Key('pp-save-areas')));
    await tester.pumpAndSettle();
    expect(b.bodies.last, {'districts': ['LK-11']});
    expect(find.text('Customers can find your profile.'), findsOneWidget);
    expect(b.actorHeaders, everyElement('a1'));
  });
}
