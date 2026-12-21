import 'dart:convert';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// A pretend backend that follows docs/api/openapi for the sign-in flow.
MockClient fakeBackend({required List<String> calls}) => MockClient((req) async {
      calls.add('${req.method} ${req.url.path}');
      switch (req.url.path) {
        case '/api/v1/auth/otp/request':
          return jsonResponse({'challenge_id': '0190f5d6-0000-7000-8000-000000000001', 'expires_in': 300, 'resend_after_seconds': 60}, 202);
        case '/api/v1/auth/otp/verify':
          final body = jsonDecode(req.body) as Map<String, dynamic>;
          if (body['code'] != '123456') {
            return jsonResponse({'error': {'code': 'auth.otp_invalid', 'message': 'That code is wrong or has expired.'}}, 401);
          }
          return jsonResponse({'access_token': 'iwa_x', 'refresh_token': 'iwr_x', 'token_type': 'Bearer', 'expires_in': 900, 'is_new_user': true}, 200);
        case '/api/v1/me':
          return jsonResponse({
            'id': 'u1',
            'preferred_locale': 'en',
            'display_name': null,
            'status': 'active',
            'phone_masked': '+9470*****01',
            'actors': [
              {'id': 'a1', 'type': 'individual', 'status': 'active', 'roles': [{'role': 'CUSTOMER', 'status': 'active'}]},
            ],
          }, 200);
        case '/api/v1/auth/logout':
          return http.Response('', 204);
      }
      return jsonResponse({'error': {'code': 'not_found', 'message': 'Not found'}}, 404);
    });

Future<AppState> makeState(List<String> calls, {Map<String, Object> prefs = const {}}) async {
  SharedPreferences.setMockInitialValues(prefs);
  final tokens = MemoryTokenStore();
  final api = ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: fakeBackend(calls: calls));
  return AppState.create(tokens: tokens, api: api);
}

void main() {
  testWidgets('first launch asks for language; choosing Sinhala shows sign-in in Sinhala', (tester) async {
    final state = await makeState([]);
    await tester.pumpWidget(IronworksApp(state: state));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('lang-si')), findsOneWidget);
    expect(find.byKey(const Key('lang-ta')), findsOneWidget);
    expect(find.byKey(const Key('lang-en')), findsOneWidget);

    await tester.tap(find.byKey(const Key('lang-si')));
    await tester.pumpAndSettle();

    expect(find.text('ඔබේ ජංගම අංකයෙන් පුරනය වන්න'), findsOneWidget);
    expect(state.prefs.getString('iw_locale'), 'si');
  });

  testWidgets('invalid number is caught on the phone without calling the server', (tester) async {
    final calls = <String>[];
    final state = await makeState(calls, prefs: {'iw_locale': 'en'});
    await tester.pumpWidget(IronworksApp(state: state));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('phone-field')), '0112345678');
    await tester.tap(find.byKey(const Key('send-code')));
    await tester.pumpAndSettle();

    expect(find.textContaining('Sri Lankan mobile number'), findsOneWidget);
    // Only the start-up settings check (GET /config) — no sign-in call for an invalid number.
    expect(calls.where((c) => !c.endsWith('/config')), isEmpty);
  });

  testWidgets('full sign-in: number, wrong code, right code, home, sign out', (tester) async {
    final calls = <String>[];
    final state = await makeState(calls, prefs: {'iw_locale': 'en'});
    await tester.pumpWidget(IronworksApp(state: state));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('phone-field')), '070 000 0001');
    await tester.tap(find.byKey(const Key('send-code')));
    await tester.pumpAndSettle();
    expect(find.textContaining('070 000 0001'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('otp-field')), '000000');
    await tester.tap(find.byKey(const Key('verify-code')));
    await tester.pumpAndSettle();
    expect(find.textContaining('wrong or has expired'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('otp-field')), '123456');
    await tester.tap(find.byKey(const Key('verify-code')));
    await tester.pumpAndSettle();

    expect(find.text('Welcome'), findsOneWidget);
    // Redesigned Home (IW-110b): search and main category tiles first, account details further down.
    expect(find.byKey(const Key('home-search')), findsOneWidget);
    expect(find.byKey(const Key('services-link')), findsOneWidget);
    await bringIntoAccountView(tester, const Key('account-phone'));
    expect(find.text('+9470*****01'), findsOneWidget);
    expect(await state.tokens.accessToken(), 'iwa_x');

    await bringIntoAccountView(tester, const Key('sign-out'));
    await tester.tap(find.byKey(const Key('sign-out')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('phone-field')), findsOneWidget);
    expect(await state.tokens.accessToken(), isNull);
    expect(calls, contains('POST /api/v1/auth/logout'));
  });
}
