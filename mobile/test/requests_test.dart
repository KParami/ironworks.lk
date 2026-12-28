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

/// Follows docs/api/openapi: /requests, /requests/feed, /requests/{id}(/as-provider|/quote), /quotes/{id}/accept|messages.
class Backend {
  final List<String> calls = [];
  final List<Map<String, dynamic>> posted = [];
  final List<String?> actorHeaders = [];
  final List<String?> idemKeys = [];
  String requestStatus = 'open';
  String quoteStatus = 'active';
  Map<String, dynamic>? myQuote;
  final List<Map<String, dynamic>> messages = [];

  Map<String, dynamic> request() => {
        'id': 'r1', 'number': 'REQ-26-ABC123', 'category': 'C.12', 'category_title': 'Gates', 'title': 'Sliding gate for my house',
        'description': 'Need a 12 ft sliding gate with a motor.', 'source_locale': 'en', 'district': {'code': 'LK-12', 'name': 'Gampaha'},
        'area': 'Kadawatha', 'scope': 'both', 'timing': 'this_month', 'budget_min': '150000.00', 'budget_max': null, 'status': requestStatus,
        'closes_at': '2026-12-21T10:00:00Z', 'created_at': '2026-12-07T10:00:00Z', 'hidden_reason': null,
      };

  Map<String, dynamic> quote() => {
        'id': 'q1', 'request_id': 'r1', 'version': 2, 'amount': '190000.50', 'price_basis': 'fixed', 'unit': null, 'includes': 'both',
        'message': 'Includes motor and fitting.', 'start_in_days': 5, 'duration_days': 3, 'valid_until': '2026-12-21', 'status': quoteStatus,
        'provider': {'profile_id': 'p1', 'name': 'Perera Steel'}, 'unread': messages.where((m) => m['mine'] == false).length, 'updated_at': '2026-12-07T10:00:00Z',
      };

  MockClient client({bool provider = false}) => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.url.path.contains('/requests') || req.url.path.contains('/quotes')) {
          actorHeaders.add(req.headers['X-Actor-Id']);
        }
        if (req.method != 'GET' && req.body.isNotEmpty) {
          posted.add(jsonDecode(req.body) as Map<String, dynamic>);
        }
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 4}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': provider ? ['customer', 'provider'] : ['customer'],
                'provider_status': provider ? 'active' : 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [{'code': 'C', 'title': 'Residential metalwork', 'module': 'service_request', 'children': [{'code': 'C.12', 'title': 'Gates', 'module': 'service_request'}]}]}, 200);
          case 'GET /api/v1/providers':
            return jsonResponse({'data': [], 'meta': {'page': 1, 'last_page': 1, 'total': 0}}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [{'code': 'LK-1', 'name': {'en': 'Western'}, 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]}]}, 200);
          case 'POST /api/v1/requests':
            idemKeys.add(req.headers['Idempotency-Key']);
            return jsonResponse(request(), 201);
          case 'GET /api/v1/requests/mine':
            return jsonResponse({'data': [request()..['quote_count'] = 1]}, 200);
          case 'GET /api/v1/requests/r1':
            return jsonResponse({...request(), 'quotes': [quote()]}, 200);
          case 'POST /api/v1/quotes/q1/accept':
            idemKeys.add(req.headers['Idempotency-Key']);
            quoteStatus = 'accepted';
            requestStatus = 'awarded';
            return jsonResponse(quote(), 200);
          case 'GET /api/v1/quotes/q1/messages':
            return jsonResponse({'data': messages}, 200);
          case 'POST /api/v1/quotes/q1/messages':
            messages.add({'id': 'm${messages.length}', 'mine': true, 'body': posted.last['body'], 'created_at': '2026-12-07T10:00:00Z', 'read': false});
            return jsonResponse(messages.last, 201);
          case 'GET /api/v1/requests/feed':
            return jsonResponse({'data': [request()..['my_quote_status'] = myQuote == null ? null : 'active'], 'meta': {'page': 1, 'last_page': 1, 'total': 1}}, 200);
          case 'GET /api/v1/requests/r1/as-provider':
            return jsonResponse({...request(), 'my_quote': myQuote}, 200);
          case 'PUT /api/v1/requests/r1/quote':
            myQuote = {...quote(), ...posted.last, 'version': 1, 'amount': posted.last['amount']};
            return jsonResponse(myQuote!, 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<void> start(WidgetTester tester, Backend b, {bool provider = false}) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en', if (provider) 'iw_actor': 'a1', if (provider) 'iw_mode': 'provider'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client(provider: provider)));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
}

Future<void> tapKey(WidgetTester tester, String key) async {
  await tester.ensureVisible(find.byKey(Key(key)));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(Key(key)));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('customer posts a request for a service, compares, accepts and messages', (tester) async {
    final b = Backend();
    await start(tester, b);
    await bringIntoView(tester, const Key('services-link'));
    await tester.tap(find.byKey(const Key('services-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('family-C')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('category-C.12')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('post-request')));
    await tester.pumpAndSettle();

    // Three steps (IW-153): Next checks the step on screen, so an empty first step goes nowhere.
    expect(find.text('Step 1 of 3'), findsOneWidget);
    await tapKey(tester, 'step-next');
    expect(find.text('Step 1 of 3'), findsOneWidget, reason: 'form errors stop the next step');
    expect(b.calls.where((c) => c == 'POST /api/v1/requests'), isEmpty, reason: 'form errors stop the request');
    await tester.enterText(find.byKey(const Key('nr-title')), 'Sliding gate for my house');
    await tester.enterText(find.byKey(const Key('nr-desc')), 'Need a 12 ft sliding gate with a motor.');
    await tapKey(tester, 'step-next');
    await tapKey(tester, 'step-next');
    expect(find.text('Step 2 of 3'), findsOneWidget, reason: 'district is needed');
    await tapKey(tester, 'nr-district');
    await tester.tap(find.text('Gampaha').last);
    await tester.pumpAndSettle();
    await tapKey(tester, 'nr-timing-this_month');
    await tapKey(tester, 'step-next');
    expect(find.text('Step 3 of 3'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('nr-min')), '150000');
    await tester.pumpAndSettle();
    expect(find.descendant(of: find.byKey(const Key('nr-summary')), matching: find.text('Sliding gate for my house')), findsOneWidget);
    await tapKey(tester, 'step-back');
    expect(find.text('Step 2 of 3'), findsOneWidget, reason: 'Back keeps what was typed');
    await tapKey(tester, 'step-next');
    await tapKey(tester, 'nr-submit');
    final sent = b.posted.last;
    expect(sent['category'], 'C.12');
    expect(sent['district'], 'LK-12');
    expect(sent['budget_min'], '150000');
    expect(sent['budget_max'], isNull);
    expect(sent['timing'], 'this_month');
    expect(b.idemKeys.single, isNotNull);

    // Detail with the quote: basis always shown with the amount.
    expect(find.text('Open for quotes'), findsOneWidget);
    expect(find.textContaining('LKR 190,000.50 · Fixed price'), findsOneWidget);
    expect(find.text('Revised (version 2)'), findsOneWidget);
    await tapKey(tester, 'quote-accept-q1');
    expect(find.textContaining('The other quotes will be declined'), findsOneWidget);
    await tester.tap(find.byKey(const Key('accept-yes')));
    await tester.pumpAndSettle();
    expect(find.text('Quote accepted'), findsOneWidget);
    expect(find.byKey(const Key('quote-accept-q1')), findsNothing);

    await tapKey(tester, 'quote-messages-q1');
    expect(find.text('No messages yet.'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('thread-input')), 'Can you come on Monday?');
    await tester.tap(find.byKey(const Key('thread-send')));
    await tester.pumpAndSettle();
    expect(find.text('Can you come on Monday?'), findsOneWidget);
    expect(b.actorHeaders, everyElement('a1'));
  });

  testWidgets('provider sees a matching request and sends a quote', (tester) async {
    final b = Backend();
    await start(tester, b, provider: true);
    await bringIntoView(tester, const Key('provider-requests'));
    await tester.tap(find.byKey(const Key('provider-requests')));
    await tester.pumpAndSettle();
    expect(find.text('Sliding gate for my house'), findsOneWidget);
    await tester.tap(find.byKey(const Key('feed-r1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('pq-amount')), '0');
    await tester.enterText(find.byKey(const Key('pq-message')), 'short');
    await tapKey(tester, 'pq-submit');
    expect(b.calls.where((c) => c == 'PUT /api/v1/requests/r1/quote'), isEmpty);
    await tester.enterText(find.byKey(const Key('pq-amount')), '185000');
    await tester.enterText(find.byKey(const Key('pq-message')), 'Includes motor, fitting and painting.');
    await tester.enterText(find.byKey(const Key('pq-start')), '5');
    await tapKey(tester, 'pq-submit');
    final q = b.posted.last;
    expect(q['amount'], '185000');
    expect(q['price_basis'], 'fixed');
    expect(q['start_in_days'], 5);
    expect(find.byKey(const Key('my-quote-status')), findsOneWidget);
    expect(find.byKey(const Key('pq-withdraw')), findsOneWidget);
  });
}
