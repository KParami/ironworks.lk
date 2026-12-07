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

/// Follows docs/api/openapi: /notifications, /requests/{id}, /requests/{id}/complete|review.
class Backend {
  final List<String> calls = [];
  Map<String, dynamic>? reviewBody;
  bool completed = false;
  bool readAll = false;

  Map<String, dynamic> request() => {
        'id': 'r1', 'number': 'REQ-26-ABC123', 'category': 'C.12', 'category_title': 'Gates', 'title': 'Sliding gate', 'description': 'Need a gate.',
        'source_locale': 'en', 'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'area': null, 'scope': 'both', 'timing': 'flexible',
        'budget_min': null, 'budget_max': null, 'status': 'awarded', 'closes_at': '2026-12-21T10:00:00Z', 'created_at': '2026-12-07T10:00:00Z',
        'hidden_reason': null, 'completed_at': completed ? '2026-12-08T10:00:00Z' : null,
        'review': reviewBody == null ? null : {'id': 'v1', 'rating': reviewBody!['rating'], 'body': reviewBody!['body'], 'reply': null, 'created_at': '2026-12-08T10:00:00Z'},
        'quotes': [],
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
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
          case 'GET /api/v1/notifications':
            return jsonResponse({'data': [
              {'id': 'n1', 'kind': 'new_quote', 'data': {'request_id': 'r1', 'quote_id': 'q1', 'title': 'Sliding gate', 'version': 1}, 'read': readAll, 'created_at': '2026-12-07T10:00:00Z'},
            ], 'unread': readAll ? 0 : 1}, 200);
          case 'POST /api/v1/notifications/read-all':
            readAll = true;
            return http.Response('', 204);
          case 'POST /api/v1/notifications/n1/read':
            return http.Response('', 204);
          case 'GET /api/v1/requests/r1':
            return jsonResponse(request(), 200);
          case 'POST /api/v1/requests/r1/complete':
            completed = true;
            return jsonResponse(request(), 200);
          case 'POST /api/v1/requests/r1/review':
            reviewBody = jsonDecode(req.body) as Map<String, dynamic>;
            return jsonResponse(request()['review'] as Object, 201);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

void main() {
  testWidgets('inbox tab shows notifications; opening one leads to the request; customer completes and reviews', (tester) async {
    final b = Backend();
    SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
    final tokens = MemoryTokenStore();
    await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
    final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
    await tester.pumpWidget(IronworksApp(state: state));
    await tester.pumpAndSettle();

    await tester.tap(find.byIcon(Icons.chat_bubble_outline));
    await tester.pumpAndSettle();
    expect(find.text('New quote for "Sliding gate"'), findsOneWidget);
    await tester.tap(find.byKey(const Key('notif-n1')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('POST /api/v1/notifications/n1/read'));
    expect(find.text('Quote accepted'), findsOneWidget);

    await tester.tap(find.byKey(const Key('request-complete')));
    await tester.pumpAndSettle();
    expect(b.completed, isTrue);
    await tester.tap(find.byKey(const Key('request-review')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('star-4')));
    await tester.pump();
    await tester.enterText(find.byKey(const Key('review-text')), 'Good work');
    await tester.tap(find.byKey(const Key('review-send')));
    await tester.pumpAndSettle();
    expect(b.reviewBody, {'rating': 4, 'body': 'Good work'});
    expect(find.byKey(const Key('request-my-review')), findsOneWidget);

    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('notif-read-all')));
    await tester.pumpAndSettle();
    expect(b.readAll, isTrue);
    expect(find.byKey(const Key('notif-read-all')), findsNothing);
  });
}
