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

/// Follows docs/api/openapi: GET /categories (public, no sign-in token).
MockClient backend(List<String?> categoryAuth, List<String> locales) => MockClient((req) async {
      switch ('${req.method} ${req.url.path}') {
        case 'GET /api/v1/config':
          return jsonResponse({'version': 4}, 200);
        case 'GET /api/v1/me':
          return jsonResponse({
            'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
            'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
          }, 200);
        case 'GET /api/v1/me/invitations':
          return jsonResponse({'data': []}, 200);
        case 'GET /api/v1/categories':
          categoryAuth.add(req.headers['Authorization']);
          final si = req.url.queryParameters['locale'] == 'si';
          locales.add(req.url.queryParameters['locale'] ?? '');
          return jsonResponse({'data': [
            {'code': 'B', 'title': si ? 'වහල සහ ආවරණ' : 'Roofing and cladding', 'module': 'service_request', 'children': [
              {'code': 'B.03', 'title': si ? 'වහල අලුත්වැඩියාව' : 'Roof repair and leak rectification', 'module': 'service_request'},
              {'code': 'B.13', 'title': si ? 'පීලි' : 'Gutters and downpipes', 'module': 'service_request'},
            ]},
            {'code': 'C', 'title': si ? 'නිවාස ලෝහ වැඩ' : 'Residential metalwork', 'module': 'service_request', 'children': [
              {'code': 'C.12', 'title': si ? 'ගේට්ටු' : 'Gates', 'module': 'service_request'},
            ]},
          ]}, 200);
      }
      return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
    });

Future<void> start(WidgetTester tester, MockClient client, {String locale = 'en'}) async {
  SharedPreferences.setMockInitialValues({'iw_locale': locale});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: client));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  await bringIntoView(tester, const Key('services-link'));
  await tester.tap(find.byKey(const Key('services-link')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('services are listed, searchable, and fetched without the sign-in token', (tester) async {
    final auth = <String?>[];
    final locales = <String>[];
    await start(tester, backend(auth, locales));
    expect(find.text('Roofing and cladding'), findsOneWidget);
    expect(find.text('Residential metalwork'), findsOneWidget);
    expect(auth, everyElement(isNull));
    expect(locales.last, 'en');

    await tester.enterText(find.byKey(const Key('services-search')), 'gutter');
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('category-B.13')), findsOneWidget);
    expect(find.byKey(const Key('family-C')), findsNothing);

    await tester.enterText(find.byKey(const Key('services-search')), 'zzz');
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('services-empty')), findsOneWidget);
  });

  testWidgets('Sinhala reader gets Sinhala service names', (tester) async {
    final locales = <String>[];
    await start(tester, backend([], locales), locale: 'si');
    expect(locales.last, 'si');
    expect(find.text('වහල සහ ආවරණ'), findsOneWidget);
    await tester.tap(find.byKey(const Key('family-C')));
    await tester.pumpAndSettle();
    expect(find.text('ගේට්ටු'), findsOneWidget);
  });
}
