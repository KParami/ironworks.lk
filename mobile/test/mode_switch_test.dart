import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/ui/illustrations.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// /me answers follow docs/api/openapi Me (available_modes, provider_status per actor).
class ModesBackend {
  String providerStatus = 'none';
  List<Map<String, String>> extraRoles = [];
  Map<String, dynamic>? config;
  final List<String> calls = [];

  Map<String, dynamic> me() => {
        'id': 'u1',
        'preferred_locale': 'en',
        'display_name': 'Nimal',
        'status': 'active',
        'phone_masked': '+9470*****01',
        'actors': [
          {
            'id': 'a1',
            'type': 'individual',
            'display_name': 'Nimal',
            'status': 'active',
            'available_modes': [
              'customer',
              if (providerStatus == 'pending_verification' || providerStatus == 'active') 'provider',
            ],
            'provider_status': providerStatus,
            'roles': [
              {'role': 'CUSTOMER', 'status': 'active'},
              ...extraRoles,
            ],
          },
        ],
      };

  MockClient client() => MockClient((req) async {
        calls.add('${req.method} ${req.url.path}');
        switch ('${req.method} ${req.url.path}') {
          case 'GET /api/v1/config' when config != null:
            return jsonResponse(config!, 200);
          case 'GET /api/v1/me':
            return jsonResponse(me(), 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'POST /api/v1/actors/a1/roles':
            providerStatus = 'pending_verification';
            return jsonResponse({'actor_id': 'a1', 'role': 'SERVICE_PROVIDER', 'status': 'pending_verification'}, 201);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<AppState> start(WidgetTester tester, ModesBackend backend, {Map<String, Object> prefs = const {'iw_locale': 'en'}}) async {
  SharedPreferences.setMockInitialValues(prefs);
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return state;
}

void main() {
  testWidgets('starts in Customer Mode on the personal profile', (tester) async {
    final state = await start(tester, ModesBackend());
    expect(state.mode, 'customer');
    expect(state.selectedActorId, 'a1');
    expect(find.byKey(const Key('customer-home')), findsOneWidget);
    expect(find.byKey(const Key('provider-home')), findsNothing);
  });

  testWidgets('become a provider from the switch, then Provider Mode shows the verification notice — no new sign-in', (tester) async {
    final backend = ModesBackend();
    final state = await start(tester, backend);

    await tester.tap(find.byKey(const Key('mode-switch')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('mode-provider-a1')), findsNothing);
    await tester.tap(find.byKey(const Key('mode-become-provider-a1')));
    await tester.pumpAndSettle();

    expect(backend.calls, contains('POST /api/v1/actors/a1/roles'));
    expect(backend.calls.where((c) => c.contains('/auth/')), isEmpty); // no sign-in again
    expect(state.mode, 'provider');
    expect(find.byKey(const Key('provider-home')), findsOneWidget);
    expect(find.byKey(const Key('provider-pending')), findsOneWidget);

    // Back to Customer Mode in one tap.
    await tester.tap(find.byKey(const Key('mode-switch')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('mode-customer-a1')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('customer-home')), findsOneWidget);
  });

  testWidgets('a saved Provider Mode is dropped when the provider role is no longer available', (tester) async {
    final backend = ModesBackend()..providerStatus = 'suspended';
    final state = await start(tester, backend, prefs: {'iw_locale': 'en', 'iw_actor': 'a1', 'iw_mode': 'provider'});
    expect(state.mode, 'customer');
    expect(find.byKey(const Key('customer-home')), findsOneWidget);
  });

  testWidgets('Provider Mode survives a restart when still allowed, in Sinhala', (tester) async {
    final backend = ModesBackend()..providerStatus = 'active';
    await start(tester, backend, prefs: {'iw_locale': 'si', 'iw_actor': 'a1', 'iw_mode': 'provider'});
    expect(find.byKey(const Key('provider-home')), findsOneWidget);
    expect(find.byKey(const Key('provider-active')), findsOneWidget);
    expect(find.text('සපයන්නා පුවරුව'), findsOneWidget);
  });

  testWidgets('provider home shows the big tiles for the profile roles (IW-110d)', (tester) async {
    bool tile(String key) => find.byWidgetPredicate((w) => w is CategoryTile && w.key == Key(key)).evaluate().isNotEmpty;
    final backend = ModesBackend()
      ..providerStatus = 'active'
      ..extraRoles = [
        {'role': 'MATERIAL_SUPPLIER', 'status': 'active'},
      ]
      ..config = {
        'version': 4,
        'modules': {
          'materials': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'},
        },
      };
    await start(tester, backend, prefs: {'iw_locale': 'en', 'iw_actor': 'a1', 'iw_mode': 'provider'});
    expect(find.byKey(const Key('provider-home')), findsOneWidget);
    // A supplier without the service role: products and price requests are tiles; service requests are not.
    expect(tile('provider-materials'), isTrue);
    expect(tile('provider-material-rfqs'), isTrue);
    expect(tile('provider-requests'), isFalse);
    expect(tile('provider-public-profile'), isTrue);
  });

  testWidgets('a provider with no specific role sees the service tiles (IW-110d)', (tester) async {
    bool tile(String key) => find.byWidgetPredicate((w) => w is CategoryTile && w.key == Key(key)).evaluate().isNotEmpty;
    final backend = ModesBackend()..providerStatus = 'active';
    await start(tester, backend, prefs: {'iw_locale': 'en', 'iw_actor': 'a1', 'iw_mode': 'provider'});
    expect(tile('provider-requests'), isTrue);
    expect(tile('provider-quotes'), isTrue);
    expect(tile('provider-materials'), isFalse); // materials module is off
  });
}
