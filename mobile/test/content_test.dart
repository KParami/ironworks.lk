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

/// Follows docs/api/openapi: /legal, /legal/{kind}, /help, /me/policies/pending, /me/policies/accept.
class Backend {
  Backend({this.pending = true});

  bool pending;
  final List<String> calls = [];
  Map<String, dynamic>? accepted;

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add('$key?${req.url.query}');
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 4}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': pending ? [
              {'kind': 'terms', 'version': 2, 'title': 'Terms of use', 'requires_acceptance': true, 'translated': true, 'published_at': '2026-12-07T10:00:00Z'},
            ] : []}, 200);
          case 'POST /api/v1/me/policies/accept':
            accepted = jsonDecode(req.body) as Map<String, dynamic>;
            pending = false;
            return http.Response('', 204);
          case 'GET /api/v1/help':
            return jsonResponse({'data': [
              {'slug': 'how-quotes-work', 'audience': 'all', 'title': 'How do quotes work?', 'body': 'Providers send a price. <b>You choose.</b>'},
            ]}, 200);
          case 'GET /api/v1/legal':
            return jsonResponse({'data': [
              {'kind': 'terms', 'version': 2, 'title': 'Terms of use', 'requires_acceptance': true, 'translated': false, 'published_at': '2026-12-07T10:00:00Z'},
            ]}, 200);
          case 'GET /api/v1/legal/terms':
            return jsonResponse({'kind': 'terms', 'version': 2, 'title': 'Terms of use', 'body': 'The full English terms.', 'requires_acceptance': true,
              'translated': false, 'published_at': '2026-12-07T10:00:00Z'}, 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<Backend> start(WidgetTester tester, {bool pending = true}) async {
  final b = Backend(pending: pending);
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('updated terms are shown after sign-in; reading and accepting records the exact version and language', (tester) async {
    final b = await start(tester);
    expect(find.byKey(const Key('policies-screen')), findsOneWidget);
    expect(find.text('Terms of use'), findsOneWidget);

    await tester.tap(find.byKey(const Key('policy-read-terms')));
    await tester.pumpAndSettle();
    expect(find.text('The full English terms.'), findsOneWidget);
    expect(find.byKey(const Key('legal-english-only')), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('policy-accept-terms')));
    await tester.pumpAndSettle();
    expect(b.accepted, {'kind': 'terms', 'version': 2, 'locale': 'en'});
    expect(find.byKey(const Key('policies-screen')), findsNothing);
    expect(find.byKey(const Key('customer-home')), findsOneWidget);
  });

  testWidgets('nothing to accept: no prompt; help shows articles as plain text and the terms', (tester) async {
    final b = await start(tester, pending: false);
    expect(find.byKey(const Key('policies-screen')), findsNothing);

    await bringIntoAccountView(tester, const Key('help-faq-link'));
    await tester.tap(find.byKey(const Key('help-faq-link')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('GET /api/v1/help?audience=customer'));
    await tester.tap(find.text('How do quotes work?'));
    await tester.pumpAndSettle();
    // Shown exactly as written — markup is never interpreted.
    expect(find.text('Providers send a price. <b>You choose.</b>'), findsOneWidget);

    await tester.tap(find.byKey(const Key('legal-terms')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('legal-document')), findsOneWidget);
    expect(find.text('Version 2'), findsOneWidget);
  });
}
