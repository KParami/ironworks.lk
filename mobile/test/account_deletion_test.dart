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

/// Follows docs/api/openapi: POST/DELETE /me/deletion, Me.status + deletion_due_at.
class DeletionBackend {
  String status = 'active';
  final List<String> calls = [];

  Map<String, dynamic> me() => {
        'id': 'u1',
        'preferred_locale': 'en',
        'status': status,
        'deletion_due_at': status == 'deletion_pending' ? '2027-01-06T10:00:00Z' : null,
        'phone_masked': '+9470*****01',
        'actors': [
          {'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []},
        ],
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        switch (key) {
          case 'GET /api/v1/me':
            return jsonResponse(me(), 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'POST /api/v1/me/deletion':
            if (req.headers['Idempotency-Key'] == null) {
              return jsonResponse({'error': {'code': 'idempotency.key_required', 'message': ''}}, 400);
            }
            status = 'deletion_pending';
            return jsonResponse({'status': status, 'deletion_due_at': '2027-01-06T10:00:00Z'}, 202);
          case 'DELETE /api/v1/me/deletion':
            status = 'active';
            return jsonResponse(me(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<AppState> start(WidgetTester tester, DeletionBackend backend) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return state;
}

void main() {
  testWidgets('delete my account: confirm, request is sent once with a key, app returns to sign-in', (tester) async {
    final backend = DeletionBackend();
    final state = await start(tester, backend);
    await bringIntoAccountView(tester, const Key('delete-account'));
    await tester.tap(find.byKey(const Key('delete-account')));
    await tester.pumpAndSettle();
    expect(find.text('Delete your account?'), findsOneWidget);
    await tester.tap(find.byKey(const Key('delete-account-confirm')));
    await tester.pumpAndSettle();

    expect(backend.calls.where((c) => c == 'POST /api/v1/me/deletion').length, 1);
    expect(state.signedIn, isFalse);
    expect(find.byKey(const Key('phone-field')), findsOneWidget);
  });

  testWidgets('cancelling the dialog sends nothing', (tester) async {
    final backend = DeletionBackend();
    await start(tester, backend);
    await bringIntoAccountView(tester, const Key('delete-account'));
    await tester.tap(find.byKey(const Key('delete-account')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(backend.calls, isNot(contains('POST /api/v1/me/deletion')));
  });

  testWidgets('a pending deletion can be cancelled from Home', (tester) async {
    final backend = DeletionBackend()..status = 'deletion_pending';
    await start(tester, backend);
    expect(find.byKey(const Key('deletion-pending')), findsOneWidget);
    await openAccount(tester);
    expect(find.byKey(const Key('delete-account')), findsNothing);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('cancel-deletion')));
    await tester.pumpAndSettle();
    expect(backend.calls, contains('DELETE /api/v1/me/deletion'));
    expect(find.byKey(const Key('deletion-pending')), findsNothing);
  });
}
