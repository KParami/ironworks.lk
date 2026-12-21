import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/features/safety/safety_menu.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// Follows docs/api/openapi tag Safety (IW-095), using a job vacancy page as the host screen.
class SafetyBackend {
  SafetyBackend(this.safetyOn);

  final bool safetyOn;
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  bool blocked = false;

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.body.isNotEmpty) {
          bodies[key] = jsonDecode(req.body) as Map<String, dynamic>;
        }
        idemKeys[key] = req.headers['Idempotency-Key'];
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 7, 'modules': {
              'employment': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'},
              'safety': {'customer': safetyOn, 'provider': safetyOn, 'min_app_version': '0.0.0'},
            }}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/vacancies':
          case 'GET /api/v1/vacancies/v1':
            final v = {
              'id': 'v1', 'number': 'JOB-27-ABC123', 'title': 'Steel fabricator (welder)', 'duties': 'Weld structural steel.', 'skills': [],
              'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'town': 'Ja-Ela', 'work_type': 'on_site', 'shift': 'day', 'employment_type': 'full_time',
              'pay': {'min': null, 'max': null, 'basis': 'negotiable'}, 'openings': 1, 'requirements': null, 'safety': null, 'benefits': null,
              'no_application_fee': true, 'employer': {'actor_id': 'e1', 'name': 'Perera Engineering', 'verification': null},
            };
            return jsonResponse(key.endsWith('v1') ? v : {'data': [v]}, 200);
          case 'POST /api/v1/reports':
            return jsonResponse({'id': 'r1', 'number': 'RPT-27-AAA111', 'status': 'received'}, 201);
          case 'POST /api/v1/me/blocks':
            blocked = true;
            return jsonResponse({'actor_id': 'e1', 'name': 'Perera Engineering', 'blocked': true}, 200);
          case 'GET /api/v1/me/blocks':
            return jsonResponse({'data': [if (blocked) {'actor_id': 'e1', 'name': 'Perera Engineering', 'created_at': '2027-03-01T00:00:00Z'}]}, 200);
          case 'DELETE /api/v1/me/blocks/e1':
            blocked = false;
            return http.Response('', 204);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<SafetyBackend> start(WidgetTester tester, {bool safetyOn = true}) async {
  tester.view.physicalSize = const Size(1080, 4000);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
  final b = SafetyBackend(safetyOn);
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

Future<void> openVacancy(WidgetTester tester) async {
  await bringIntoView(tester, const Key('jobs-link'));
  await tester.tap(find.byKey(const Key('jobs-link')));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(const Key('jb-v-v1')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('report a vacancy with a reason, block its owner, then unblock', (tester) async {
    final b = await start(tester);
    await openVacancy(tester);

    await tester.tap(find.byKey(const Key('sf-menu')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-report')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-send')));
    await tester.pumpAndSettle();
    expect(find.text('Choose a reason.'), findsOneWidget);
    expect(b.calls, isNot(contains('POST /api/v1/reports')));
    await tester.tap(find.byKey(const Key('sf-r-fee_request')));
    await tester.enterText(find.byKey(const Key('sf-details')), 'They asked for LKR 5,000 before the interview.');
    await tester.tap(find.byKey(const Key('sf-send')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/reports'], {
      'target_type': 'job_vacancy', 'target_id': 'v1', 'reason': 'fee_request', 'details': 'They asked for LKR 5,000 before the interview.',
    });
    expect(b.idemKeys['POST /api/v1/reports'], isNotNull);
    expect(find.byKey(const Key('sf-sent')), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('sf-menu')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-block')));
    await tester.pumpAndSettle();
    expect(find.text('Block Perera Engineering?'), findsOneWidget);
    await tester.tap(find.byKey(const Key('sf-block-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/me/blocks'], {'target_type': 'job_vacancy', 'target_id': 'v1'});

    // Back home → blocked accounts → unblock.
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();
    await bringIntoAccountView(tester, const Key('blocked-accounts-link'));
    await tester.tap(find.byKey(const Key('blocked-accounts-link')));
    await tester.pumpAndSettle();
    expect(find.text('Perera Engineering'), findsOneWidget);
    await tester.tap(find.byKey(const Key('sf-unblock-e1')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('DELETE /api/v1/me/blocks/e1'));
    expect(find.byKey(const Key('sf-no-blocks')), findsOneWidget);
  });

  testWidgets('no report or block controls while the safety module is off', (tester) async {
    await start(tester, safetyOn: false);
    await openAccount(tester);
    expect(find.byKey(const Key('account-page')), findsOneWidget);
    expect(find.byKey(const Key('blocked-accounts-link')), findsNothing);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await openVacancy(tester);
    expect(find.byKey(const Key('sf-menu')), findsNothing);
  });

  testWidgets('conversation report can attach messages; block needs no account id', (tester) async {
    final b = await start(tester);
    final nav = Navigator.of(tester.element(find.byType(Scaffold).first));
    nav.push(MaterialPageRoute<void>(builder: (_) => Scaffold(appBar: AppBar(actions: const [SafetyMenu.conversation(actorId: 'a1', kind: 'job_application', id: 'j1')]))));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-menu')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-report')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-r-abusive')));
    await tester.tap(find.byKey(const Key('sf-include')));
    await tester.tap(find.byKey(const Key('sf-send')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/reports'], {
      'target_type': 'conversation', 'target_id': 'j1', 'conversation_kind': 'job_application', 'reason': 'abusive', 'include_messages': true,
    });
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-menu')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sf-block')));
    await tester.pumpAndSettle();
    expect(find.text('Block this person?'), findsOneWidget);
    await tester.tap(find.byKey(const Key('sf-block-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/me/blocks'], {'target_type': 'conversation', 'target_id': 'j1', 'conversation_kind': 'job_application'});
  });
}
