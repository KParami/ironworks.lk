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

/// Follows docs/api/openapi: /me/consents, /me/consents/{purpose}, /privacy-requests.
class PrivacyBackend {
  final Map<String, bool> consents = {'marketing_sms': false, 'marketing_push': false, 'marketing_email': false};
  final List<Map<String, dynamic>> requests = [];
  final List<String> calls = [];
  final Set<String> keys = {};
  bool failNextSubmit = false;

  Map<String, dynamic> consent(String p) => {'purpose': p, 'granted': consents[p], 'changed_at': null};

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (key == 'GET /api/v1/me') {
          return jsonResponse({
            'id': 'u1',
            'preferred_locale': 'en',
            'status': 'active',
            'deletion_due_at': null,
            'phone_masked': '+9470*****01',
            'actors': [
              {'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []},
            ],
          }, 200);
        }
        if (key == 'GET /api/v1/me/invitations') {
          return jsonResponse({'data': []}, 200);
        }
        if (key == 'GET /api/v1/me/consents') {
          return jsonResponse({'data': [for (final p in consents.keys) consent(p)]}, 200);
        }
        if (req.method == 'PUT' && req.url.path.startsWith('/api/v1/me/consents/')) {
          final p = req.url.pathSegments.last;
          consents[p] = (jsonDecode(req.body) as Map<String, dynamic>)['granted'] == true;
          return jsonResponse(consent(p), 200);
        }
        if (key == 'GET /api/v1/privacy-requests') {
          return jsonResponse({'data': requests}, 200);
        }
        if (key == 'POST /api/v1/privacy-requests') {
          final idem = req.headers['Idempotency-Key'];
          if (idem == null) {
            return jsonResponse({'error': {'code': 'idempotency.key_required', 'message': ''}}, 400);
          }
          keys.add(idem);
          if (failNextSubmit) {
            failNextSubmit = false;
            return jsonResponse({'error': {'code': 'privacy.request_open', 'message': 'You already have an open request of this kind.'}}, 409);
          }
          final body = jsonDecode(req.body) as Map<String, dynamic>;
          final r = {
            'id': 'r${requests.length + 1}',
            'type': body['type'],
            'status': 'submitted',
            'details': body['details'],
            'due_at': '2027-01-06T10:00:00Z',
            'created_at': '2026-12-07T10:00:00Z',
            'closed_at': null,
            'outcome_note': null,
          };
          requests.insert(0, r);
          return jsonResponse(r, 201);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<void> openCentre(WidgetTester tester, PrivacyBackend backend) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  await bringIntoAccountView(tester, const Key('privacy-centre-link'));
  await tester.tap(find.byKey(const Key('privacy-centre-link')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('marketing is off by default and can be switched on and off', (tester) async {
    final backend = PrivacyBackend();
    await openCentre(tester, backend);
    expect(find.byKey(const Key('privacy-requests-empty')), findsOneWidget);
    final sms = find.byKey(const Key('consent-marketing_sms'));
    expect(tester.widget<SwitchListTile>(sms).value, isFalse);
    await tester.tap(sms);
    await tester.pumpAndSettle();
    expect(backend.consents['marketing_sms'], isTrue);
    expect(tester.widget<SwitchListTile>(sms).value, isTrue);
    await tester.tap(sms);
    await tester.pumpAndSettle();
    expect(backend.consents['marketing_sms'], isFalse);
    expect(backend.consents['marketing_push'], isFalse);
  });

  testWidgets('a privacy request is sent with a key, a refusal is shown, and the list updates', (tester) async {
    final backend = PrivacyBackend()..failNextSubmit = true;
    await openCentre(tester, backend);
    await bringIntoView(tester, const Key('new-privacy-request'));
    await tester.tap(find.byKey(const Key('new-privacy-request')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('privacy-details')), 'My orders since June');
    await tester.tap(find.byKey(const Key('privacy-submit')));
    await tester.pumpAndSettle();
    expect(find.text('You already have an open request of this kind.'), findsOneWidget); // dialog stays open

    await tester.tap(find.byKey(const Key('privacy-submit')));
    await tester.pumpAndSettle();
    expect(backend.keys.length, 1, reason: 'a retry from the same dialog reuses its Idempotency-Key');
    expect(backend.requests.single['type'], 'access');
    expect(backend.requests.single['details'], 'My orders since June');
    expect(find.byKey(const Key('privacy-request-r1')), findsOneWidget);
    expect(find.textContaining('Answer by'), findsOneWidget);
  });
}
