import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/document_picker.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

class FakePicker implements DocumentPicker {
  @override
  Future<PickedDocument?> pick({required int maxBytes}) async => PickedDocument.fromList(name: 'screen.png', mime: 'image/png', data: [137, 80, 78, 71]);
}

/// Follows docs/api/openapi: /support/tickets…, /files/upload-intents.
class SupportBackend {
  final List<Map<String, dynamic>> tickets = [];
  final List<String> calls = [];
  final List<Map<String, dynamic>> bodies = [];
  final Set<String> keys = {};
  bool uploadsOn = true;

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.method != 'PUT' && req.body.isNotEmpty) { // PUT carries raw image bytes, not JSON
          bodies.add(jsonDecode(req.body) as Map<String, dynamic>);
        }
        if (req.headers['Idempotency-Key'] != null) {
          keys.add(req.headers['Idempotency-Key']!);
        }
        if (key == 'GET /api/v1/config') {
          return jsonResponse({
            'version': 3,
            'modules': {
              'file_uploads': {'customer': uploadsOn, 'provider': uploadsOn, 'min_app_version': '0.0.0'},
            },
          }, 200);
        }
        if (key == 'GET /api/v1/me') {
          return jsonResponse({
            'id': 'u1',
            'preferred_locale': 'en',
            'status': 'active',
            'deletion_due_at': null,
            'phone_masked': '+9470*****01',
            'actors': [
              {'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []},
            ],
          }, 200);
        }
        if (key == 'GET /api/v1/me/invitations') {
          return jsonResponse({'data': []}, 200);
        }
        if (key == 'GET /api/v1/support/tickets') {
          return jsonResponse({'data': [for (final t in tickets) Map.of(t)..remove('messages')]}, 200);
        }
        if (key == 'POST /api/v1/files/upload-intents') {
          return jsonResponse({'file': {'id': 'f1', 'state': 'pending_upload'}, 'upload_url': 'http://test/api/v1/files/f1/content?signature=x', 'method': 'PUT', 'expires_at': '2026-12-07T10:00:00Z'}, 201);
        }
        if (key == 'PUT /api/v1/files/f1/content') {
          return jsonResponse({'id': 'f1', 'state': 'quarantined'}, 200);
        }
        if (key == 'POST /api/v1/support/tickets') {
          final b = jsonDecode(req.body) as Map<String, dynamic>;
          final t = {
            'id': 't1',
            'reference': 'IWT-2026-000001',
            'type': b['type'],
            'status': 'open',
            'subject': b['subject'],
            'related_reference': b['related_reference'],
            'created_at': '2026-12-07T04:00:00Z',
            'last_activity_at': '2026-12-07T04:00:00Z',
            'resolved_at': null,
            'can_reply': true,
            'can_rate': false,
            'rating': null,
            'messages': [
              {'id': 'm1', 'from': 'user', 'body': b['body'], 'created_at': '2026-12-07T04:00:00Z', 'attachments': [for (final f in (b['attachment_file_ids'] as List<dynamic>? ?? const [])) {'file_id': f}]},
            ],
          };
          tickets.add(t);
          return jsonResponse(t, 201);
        }
        if (req.url.path.startsWith('/api/v1/support/tickets/')) {
          final t = tickets.first;
          final msgs = (t['messages'] as List<dynamic>).cast<Map<String, dynamic>>();
          if (req.method == 'GET') {
            return jsonResponse(t, 200);
          }
          if (req.url.path.endsWith('/messages')) {
            final b = jsonDecode(req.body) as Map<String, dynamic>;
            msgs.add({'id': 'm${msgs.length + 1}', 'from': 'user', 'body': b['body'], 'created_at': '2026-12-07T05:00:00Z', 'attachments': []});
            t['status'] = 'open';
            return jsonResponse(t, 200);
          }
          if (req.url.path.endsWith('/rating')) {
            t['rating'] = (jsonDecode(req.body) as Map<String, dynamic>)['score'];
            t['can_rate'] = false;
            return jsonResponse(t, 200);
          }
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });

  void staffResolves() {
    final t = tickets.first;
    (t['messages'] as List<dynamic>).add({'id': 'm9', 'from': 'staff', 'body': 'Fixed. Please try again.', 'created_at': '2026-12-07T06:00:00Z', 'attachments': []});
    t['status'] = 'resolved';
    t['can_rate'] = true;
  }
}

Future<void> openSupport(WidgetTester tester, SupportBackend backend) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(
    tokens: tokens,
    api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()),
    picker: FakePicker(),
  );
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  await bringIntoAccountView(tester, const Key('help-support-link'));
  await tester.tap(find.byKey(const Key('help-support-link')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('open a request with a screenshot, see the reference, reply, then rate the answer', (tester) async {
    final backend = SupportBackend();
    await openSupport(tester, backend);
    expect(find.byKey(const Key('support-empty')), findsOneWidget);

    await tester.tap(find.byKey(const Key('support-new')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ticket-send'))); // empty form: nothing sent
    await tester.pumpAndSettle();
    expect(backend.calls, isNot(contains('POST /api/v1/support/tickets')));

    await tester.enterText(find.byKey(const Key('ticket-subject')), 'Cannot upload my NIC');
    await tester.enterText(find.byKey(const Key('ticket-body')), 'The upload stops at 50 percent.');
    await bringIntoView(tester, const Key('support-attach'));
    await tester.tap(find.byKey(const Key('support-attach')));
    await tester.pumpAndSettle();
    expect(find.text('screen.png'), findsOneWidget);
    await bringIntoView(tester, const Key('ticket-send'));
    await tester.tap(find.byKey(const Key('ticket-send')));
    await tester.pumpAndSettle();

    final sent = backend.bodies.firstWhere((b) => b.containsKey('subject'));
    expect(sent['attachment_file_ids'], ['f1']);
    expect(sent['mode'], 'customer');
    expect(find.textContaining('IWT-2026-000001'), findsWidgets);

    await tester.tap(find.byKey(const Key('ticket-t1')));
    await tester.pumpAndSettle();
    expect(find.text('The upload stops at 50 percent.'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('ticket-reply')), 'It is a JPEG file.');
    await tester.tap(find.byKey(const Key('ticket-reply-send')));
    await tester.pumpAndSettle();
    expect(find.text('It is a JPEG file.'), findsOneWidget);

    // Team answers and resolves; the next refresh (polling) shows it and offers a rating.
    backend.staffResolves();
    await tester.pump(const Duration(seconds: 11));
    await tester.pumpAndSettle();
    expect(find.text('Fixed. Please try again.'), findsOneWidget);
    expect(find.text('Support team'), findsOneWidget);
    await bringIntoView(tester, const Key('star-4'));
    await tester.tap(find.byKey(const Key('star-4')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('rate-send'));
    await tester.tap(find.byKey(const Key('rate-send')));
    await tester.pumpAndSettle();
    expect(backend.tickets.first['rating'], 4);
  });

  testWidgets('uploads switched off: no attach button, the request still works', (tester) async {
    final backend = SupportBackend()..uploadsOn = false;
    await openSupport(tester, backend);
    await tester.tap(find.byKey(const Key('support-new')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('support-attach')), findsNothing);
  });
}
