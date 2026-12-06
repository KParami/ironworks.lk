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
  PickedDocument? next = PickedDocument.fromList(name: 'nic.jpg', mime: 'image/jpeg', data: [0xFF, 0xD8, 0xFF, 1, 2]);
  String? failWith;
  int calls = 0;

  @override
  Future<PickedDocument?> pick({required int maxBytes}) async {
    calls++;
    if (failWith != null) {
      throw PickerException(failWith!);
    }
    return next;
  }
}

/// Follows docs/api/openapi: /verification-cases, /files/upload-intents, signed PUT upload.
class VerificationBackend {
  bool uploadsOn = true;
  String caseStatus = 'none'; // none = no case yet
  String? message;
  final List<Map<String, dynamic>> docs = [];
  final List<String> calls = [];
  final List<String?> actorHeaders = [];
  String uploadedMime = '';

  Map<String, dynamic> theCase() => {
        'id': 'c1',
        'actor_id': 'a1',
        'role': 'SERVICE_PROVIDER',
        'status': caseStatus,
        'applicant_note': null,
        'message': message,
        'scope': caseStatus == 'approved' ? ['identity'] : [],
        'submitted_at': null,
        'decided_at': null,
        'expires_at': caseStatus == 'approved' ? '2028-12-07T00:00:00Z' : null,
        'documents': docs,
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        // The signed content upload is bound by its signature, not by a profile header.
        if (req.url.path.contains('verification') || req.url.path.endsWith('/upload-intents')) {
          actorHeaders.add(req.headers['X-Actor-Id']);
        }
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({
              'version': 2,
              'modules': {
                'file_uploads': {'customer': false, 'provider': uploadsOn, 'min_app_version': '0.0.0'},
              },
            }, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1',
              'preferred_locale': 'en',
              'status': 'active',
              'deletion_due_at': null,
              'phone_masked': '+9470*****01',
              'actors': [
                {
                  'id': 'a1',
                  'type': 'individual',
                  'display_name': 'Nimal',
                  'status': 'active',
                  'available_modes': ['customer', 'provider'],
                  'provider_status': 'pending_verification',
                  'roles': [
                    {'role': 'CUSTOMER', 'status': 'active', 'verification_scope': null},
                    {'role': 'SERVICE_PROVIDER', 'status': 'pending_verification', 'verification_scope': null},
                  ],
                },
              ],
            }, 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/verification-cases':
            return jsonResponse({'data': [if (caseStatus != 'none') theCase()]}, 200);
          case 'POST /api/v1/verification-cases':
            caseStatus = 'draft';
            return jsonResponse(theCase(), 201);
          case 'POST /api/v1/files/upload-intents':
            if (!uploadsOn) {
              return jsonResponse({'error': {'code': 'module.disabled', 'message': 'Switched off'}}, 403);
            }
            uploadedMime = (jsonDecode(req.body) as Map<String, dynamic>)['mime'] as String;
            return jsonResponse({
              'file': {'id': 'f1', 'state': 'pending_upload'},
              'upload_url': 'http://test/api/v1/files/f1/content?expires=1&u=u1&signature=x',
              'method': 'PUT',
              'expires_at': '2026-12-07T10:00:00Z',
            }, 201);
          case 'PUT /api/v1/files/f1/content':
            return jsonResponse({'id': 'f1', 'state': 'quarantined'}, 200);
          case 'POST /api/v1/verification-cases/c1/documents':
            final body = jsonDecode(req.body) as Map<String, dynamic>;
            docs.add({'id': 'd${docs.length + 1}', 'kind': body['kind'], 'file_id': body['file_id']});
            return jsonResponse(theCase(), 201);
          case 'POST /api/v1/verification-cases/c1/submit':
            caseStatus = 'submitted';
            return jsonResponse(theCase(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<void> openVerification(WidgetTester tester, VerificationBackend backend, FakePicker picker) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en', 'iw_actor': 'a1', 'iw_mode': 'provider'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(
    tokens: tokens,
    api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()),
    picker: picker,
  );
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  expect(find.byKey(const Key('provider-pending')), findsOneWidget);
  await tester.tap(find.byKey(const Key('provider-pending')));
  await tester.pumpAndSettle();
  expect(find.byKey(const Key('verification-screen')), findsOneWidget);
}

void main() {
  testWidgets('start, upload a document, send for checking', (tester) async {
    final backend = VerificationBackend();
    final picker = FakePicker();
    await openVerification(tester, backend, picker);
    expect(find.text('Not started'), findsOneWidget);

    await tester.tap(find.byKey(const Key('verification-start-SERVICE_PROVIDER')));
    await tester.pumpAndSettle();
    expect(find.text('Not sent yet'), findsOneWidget);
    final submit = find.byKey(const Key('verification-submit-SERVICE_PROVIDER'));
    expect(tester.widget<FilledButton>(submit).onPressed, isNull); // no documents yet

    await tester.tap(find.byKey(const Key('verification-add-SERVICE_PROVIDER')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('kind-nic_front')));
    await tester.pumpAndSettle();
    expect(picker.calls, 1);
    expect(backend.calls, containsAllInOrder(['POST /api/v1/files/upload-intents', 'PUT /api/v1/files/f1/content', 'POST /api/v1/verification-cases/c1/documents']));
    expect(backend.uploadedMime, 'image/jpeg');
    expect(find.byKey(const Key('verification-doc-d1')), findsOneWidget);

    await bringIntoView(tester, const Key('verification-submit-SERVICE_PROVIDER'));
    await tester.tap(find.byKey(const Key('verification-submit-SERVICE_PROVIDER')));
    await tester.pumpAndSettle();
    expect(find.text('Waiting to be checked'), findsOneWidget);
    // Every verification and file call names the profile.
    expect(backend.actorHeaders.where((h) => h != 'a1'), isEmpty);
  });

  testWidgets('more information requested: the team message is shown; too-large file is explained', (tester) async {
    final backend = VerificationBackend()
      ..caseStatus = 'more_info'
      ..message = 'Please add the back of your NIC';
    final picker = FakePicker()..failWith = 'too_large';
    await openVerification(tester, backend, picker);
    expect(find.text('More information needed'), findsOneWidget);
    expect(find.text('Please add the back of your NIC'), findsOneWidget);
    await tester.tap(find.byKey(const Key('verification-add-SERVICE_PROVIDER')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('kind-nic_back')));
    await tester.pumpAndSettle();
    expect(find.textContaining('too large'), findsOneWidget);
    expect(backend.calls, isNot(contains('POST /api/v1/files/upload-intents')));
  });

  testWidgets('uploads switched off by the admin: no add button, clear notice', (tester) async {
    final backend = VerificationBackend()
      ..uploadsOn = false
      ..caseStatus = 'draft';
    await openVerification(tester, backend, FakePicker());
    expect(find.byKey(const Key('verification-uploads-off')), findsOneWidget);
    expect(find.byKey(const Key('verification-add-SERVICE_PROVIDER')), findsNothing);
  });

  testWidgets('approved: shows what was checked, never documents', (tester) async {
    final backend = VerificationBackend()..caseStatus = 'approved';
    await openVerification(tester, backend, FakePicker());
    expect(find.text('Verified'), findsOneWidget);
    expect(find.textContaining('identity'), findsOneWidget);
    expect(find.byKey(const Key('verification-add-SERVICE_PROVIDER')), findsNothing);
  });
}
