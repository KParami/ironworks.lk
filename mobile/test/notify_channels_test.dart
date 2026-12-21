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

/// Follows docs/api/openapi /me/email and /me/notification-channels (IW-106).
class ChannelsBackend {
  final Map<String, Map<String, dynamic>> bodies = {};
  bool sms = true;
  bool email = true;
  String? verified;
  String? pending;

  Map<String, dynamic> me() => {
        'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
        'email': verified, 'email_pending': pending, 'notify_sms': sms, 'notify_email': email,
        'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        if (req.body.isNotEmpty) {
          bodies[key] = jsonDecode(req.body) as Map<String, dynamic>;
        }
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 1, 'modules': {}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse(me(), 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': []}, 200);
          case 'PATCH /api/v1/me/notification-channels':
            sms = bodies[key]!['sms'] as bool? ?? sms;
            email = bodies[key]!['email'] as bool? ?? email;
            return jsonResponse({'notify_sms': sms, 'notify_email': email}, 200);
          case 'PUT /api/v1/me/email':
            final e = bodies[key]!['email'] as String?;
            if (e == null) {
              verified = null;
              pending = null;
            } else {
              pending = e;
            }
            return jsonResponse({'email': verified, 'email_pending': pending}, 202);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<ChannelsBackend> start(WidgetTester tester) async {
  tester.view.physicalSize = const Size(1080, 4000);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
  final b = ChannelsBackend();
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('person turns SMS off and adds an email that waits for its link', (tester) async {
    final b = await start(tester);
    await bringIntoAccountView(tester, const Key('notify-channels-link'));
    await tester.tap(find.byKey(const Key('notify-channels-link')));
    await tester.pumpAndSettle();
    expect(find.text('Add and check an email below first.'), findsOneWidget);

    await tester.tap(find.byKey(const Key('nc-sms')));
    await tester.pumpAndSettle();
    expect(b.bodies['PATCH /api/v1/me/notification-channels'], {'sms': false});
    expect(tester.widget<SwitchListTile>(find.byKey(const Key('nc-sms'))).value, isFalse);

    await tester.enterText(find.byKey(const Key('nc-email-field')), 'not an email');
    await tester.tap(find.byKey(const Key('nc-save-email')));
    await tester.pumpAndSettle();
    expect(find.text('Enter a valid email address.'), findsOneWidget);
    expect(b.bodies.containsKey('PUT /api/v1/me/email'), isFalse);

    await tester.enterText(find.byKey(const Key('nc-email-field')), 'kamal@example.test');
    await tester.tap(find.byKey(const Key('nc-save-email')));
    await tester.pumpAndSettle();
    expect(b.bodies['PUT /api/v1/me/email'], {'email': 'kamal@example.test'});
    expect(find.text('Waiting for the link sent to kamal@example.test.'), findsOneWidget);
    expect(find.byKey(const Key('nc-notice')), findsOneWidget);

    await tester.enterText(find.byKey(const Key('nc-email-field')), '');
    await tester.tap(find.byKey(const Key('nc-save-email')));
    await tester.pumpAndSettle();
    expect(b.bodies['PUT /api/v1/me/email'], {'email': null});
    expect(find.text('Email removed.'), findsOneWidget);
  });
}
