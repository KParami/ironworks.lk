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

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// Pretend backend for the IW-013 endpoints (docs/api/openapi), with in-memory state.
class FakeBackend {
  final requests = <http.Request>[];
  bool hasBusiness = false;
  bool provider = false;
  bool invitationOpen = true;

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
            'organization_id': null,
            'display_name': 'Nimal',
            'status': 'active',
            'roles': [
              {'role': 'CUSTOMER', 'status': 'active'},
              if (provider) {'role': 'SERVICE_PROVIDER', 'status': 'pending_verification'},
            ],
          },
          if (hasBusiness)
            {
              'id': 'a2',
              'type': 'organization',
              'organization_id': 'o1',
              'display_name': 'Nimal Welding',
              'status': 'active',
              'roles': [{'role': 'CUSTOMER', 'status': 'active'}],
            },
        ],
      };

  MockClient client() => MockClient((req) async {
        requests.add(req);
        final path = req.url.path.replaceFirst('/api/v1', '');
        switch ('${req.method} $path') {
          case 'GET /me':
            return jsonResponse(me(), 200);
          case 'GET /me/invitations':
            return jsonResponse({
              'data': [
                if (invitationOpen)
                  {'membership_id': 'm9', 'organization_id': 'o9', 'organization_name': 'Silva Steel', 'org_role': 'supervisor', 'invited_at': '2026-12-06T10:00:00Z'},
              ],
            }, 200);
          case 'POST /organizations':
            if (req.headers['Idempotency-Key'] == null) {
              return jsonResponse({'error': {'code': 'idempotency.key_required', 'message': 'key'}}, 400);
            }
            hasBusiness = true;
            return jsonResponse({'id': 'o1', 'actor_id': 'a2', 'legal_name': 'Nimal Welding', 'my_role': 'owner', 'has_br_number': false}, 201);
          case 'POST /actors/a1/roles':
            provider = true;
            return jsonResponse({'actor_id': 'a1', 'role': 'SERVICE_PROVIDER', 'status': 'pending_verification'}, 201);
          case 'POST /memberships/m9/accept':
            invitationOpen = false;
            return jsonResponse({'id': 'm9', 'status': 'active', 'org_role': 'supervisor'}, 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': 'Not found'}}, 404);
      });
}

Future<(AppState, FakeBackend)> signedInApp(WidgetTester tester) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final backend = FakeBackend();
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return (state, backend);
}

void main() {
  testWidgets('create a business: sends an Idempotency-Key and shows the new business profile', (tester) async {
    final (_, backend) = await signedInApp(tester);

    await tester.ensureVisible(find.byKey(const Key('create-business-button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('create-business-button')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('create-business')));
    await tester.pumpAndSettle();
    expect(find.text('Required'), findsOneWidget); // empty name is caught on the phone

    await tester.enterText(find.byKey(const Key('legal-name')), 'Nimal Welding');
    await tester.tap(find.byKey(const Key('create-business')));
    await tester.pumpAndSettle();

    final create = backend.requests.firstWhere((r) => r.url.path.endsWith('/organizations'));
    expect(create.headers['Idempotency-Key'], hasLength(32));
    expect(jsonDecode(create.body), {'legal_name': 'Nimal Welding', 'business_type': 'sole_proprietor'});
    expect(find.textContaining('Nimal Welding'), findsWidgets);
  });

  testWidgets('offer my services adds the provider role as waiting for verification', (tester) async {
    final (_, backend) = await signedInApp(tester);

    await tester.ensureVisible(find.byKey(const Key('become-provider-a1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('become-provider-a1')));
    await tester.pumpAndSettle();

    expect(backend.provider, isTrue);
    expect(find.textContaining('Service provider — Waiting for verification'), findsOneWidget);
    expect(find.byKey(const Key('become-provider-a1')), findsNothing);
  });

  testWidgets('an open invitation can be accepted from Home', (tester) async {
    final (_, backend) = await signedInApp(tester);

    await tester.ensureVisible(find.byKey(const Key('accept-m9')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Silva Steel invited you as Supervisor'), findsOneWidget);
    await tester.tap(find.byKey(const Key('accept-m9')));
    await tester.pumpAndSettle();

    expect(backend.invitationOpen, isFalse);
    expect(find.byKey(const Key('invitations-card')), findsNothing);
  });
}
