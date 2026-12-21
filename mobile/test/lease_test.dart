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

/// Follows docs/api/openapi tag Lease (IW-090).
class LeaseBackend {
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  bool termsPublished = true;
  String leaseStatus = 'accepted';
  bool recorded = false;

  Map<String, dynamic> offer(int v, String status, String rent) => {
        'id': 'o$v', 'inquiry_id': 'q1', 'version': v, 'status': status, 'unit': 'Whole warehouse', 'start_date': '2099-04-01', 'end_date': '2101-03-31',
        'rent': rent, 'rent_period': 'month', 'payment_schedule': 'Monthly in advance', 'deposit': '2400000.00', 'advance': null, 'fees': null,
        'inclusions': null, 'restrictions': null, 'maintenance': null, 'notice_days': 90, 'renewal': null, 'conditions': null, 'valid_until': '2099-03-20',
        'sent_at': '2027-03-01T00:00:00Z',
      };

  Map<String, dynamic> lease(String side) => {
        'id': 'l1', 'number': 'LSE-27-AAA111', 'side': side, 'status': leaseStatus, 'start_date': '2099-04-01', 'end_date': '2101-03-31', 'terms_version': 3,
        'acknowledged_at': '2027-03-01T00:00:00Z', 'confirmed_at': null, 'closed_reason': null, 'closed_by': null,
        'listing': {'id': 'p1', 'number': 'PRP-27-X', 'title': 'Warehouse lease in Biyagama', 'town': 'Biyagama'}, 'other_party': side == 'owner' ? 'Silva' : 'Perera Holdings',
        'offer': offer(2, 'accepted', '780000.00'), 'exact_address': 'Lot 7, Zone Road, Biyagama',
        'events': [
          {'id': 'e1', 'side': 'system', 'kind': 'status', 'body': 'accepted v2', 'amount': null, 'event_date': null, 'created_at': '2027-03-01T00:00:00Z'},
          if (recorded) {'id': 'e2', 'side': side, 'kind': 'handover', 'body': 'Keys 1-4 handed over', 'amount': null, 'event_date': null, 'created_at': '2027-03-02T00:00:00Z'},
        ],
      };

  Map<String, dynamic> inquiry(String side) => {
        'id': 'q1', 'number': 'PIQ-27-Q', 'side': side, 'status': 'answered', 'purpose': 'lease', 'area_needed': null, 'move_in': null, 'duration_months': 24,
        'budget': null, 'intended_use': 'Storage', 'message': null, 'decline_reason': null, 'address_shared': false, 'created_at': '2027-03-01T00:00:00Z',
        'listing': {'id': 'p1', 'number': 'PRP-27-X', 'title': 'Warehouse lease in Biyagama', 'town': 'Biyagama', 'owner': 'Perera Holdings'}, 'viewings': [],
        if (side == 'seeker') 'exact_address': null else 'seeker': 'Silva',
      };

  MockClient client(String side) => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.body.isNotEmpty) {
          bodies[key] = jsonDecode(req.body) as Map<String, dynamic>;
        }
        idemKeys[key] = req.headers['Idempotency-Key'];
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 8, 'modules': {
              'property': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'},
              'lease': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'},
            }}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
          case 'GET /api/v1/me/property-favorites':
          case 'GET /api/v1/categories':
          case 'GET /api/v1/geo/districts':
          case 'GET /api/v1/properties':
          case 'GET /api/v1/me/property-listings':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/me/property-inquiries':
          case 'GET /api/v1/me/property-inquiries/received':
            return jsonResponse({'data': [inquiry(side)]}, 200);
          case 'GET /api/v1/property-inquiries/q1':
            return jsonResponse(inquiry(side), 200);
          case 'GET /api/v1/property-inquiries/q1/lease-offers':
            return jsonResponse({'data': [offer(2, 'sent', '780000.00'), offer(1, 'superseded', '800000.00')]}, 200);
          case 'GET /api/v1/lease-terms':
            return jsonResponse(termsPublished ? {'published': true, 'version': 3, 'title': 'Lease terms', 'body': 'The app record is not a lease agreement.'} : {'published': false}, 200);
          case 'POST /api/v1/lease-offers/o2/accept':
            return jsonResponse(lease('seeker'), 201);
          case 'GET /api/v1/me/leases':
            return jsonResponse({'data': [lease(side)]}, 200);
          case 'GET /api/v1/leases/l1':
            return jsonResponse(lease(side), 200);
          case 'POST /api/v1/leases/l1/confirm':
            leaseStatus = 'confirmed';
            return jsonResponse(lease(side), 200);
          case 'POST /api/v1/leases/l1/records':
            recorded = true;
            return jsonResponse(lease(side), 201);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<LeaseBackend> start(WidgetTester tester, String side, {bool terms = true}) async {
  tester.view.physicalSize = const Size(1080, 6000);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
  final b = LeaseBackend()..termsPublished = terms;
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client(side)));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

Future<void> openInquiryAsSeeker(WidgetTester tester) async {
  await bringIntoView(tester, const Key('property-link'));
  await tester.tap(find.byKey(const Key('property-link')));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(const Key('pr-my-inquiries')));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(const Key('pq-q1')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('seeker reads the terms, acknowledges and accepts the exact latest version', (tester) async {
    final b = await start(tester, 'seeker');
    await openInquiryAsSeeker(tester);
    expect(find.text('Version 2 · Open'), findsOneWidget);
    expect(find.text('1 earlier versions'), findsOneWidget);

    await tester.tap(find.byKey(const Key('ls-accept')));
    await tester.pumpAndSettle();
    expect(find.text('The app record is not a lease agreement.'), findsOneWidget);
    // The accept button stays disabled until the acknowledgement is ticked.
    await tester.tap(find.byKey(const Key('ls-accept-ok')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/lease-offers/o2/accept')));
    await tester.tap(find.byKey(const Key('ls-ack')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ls-accept-ok')));
    await tester.pumpAndSettle();

    expect(b.bodies['POST /api/v1/lease-offers/o2/accept'], {'version': 2, 'terms_version': 3, 'acknowledge': true, 'locale': 'en'});
    expect(b.idemKeys['POST /api/v1/lease-offers/o2/accept'], isNotNull);
    expect(find.byKey(const Key('ls-page')), findsOneWidget);
    expect(find.text('Lot 7, Zone Road, Biyagama'), findsOneWidget);
  });

  testWidgets('without published lease terms the seeker cannot accept', (tester) async {
    final b = await start(tester, 'seeker', terms: false);
    await openInquiryAsSeeker(tester);
    await tester.tap(find.byKey(const Key('ls-accept')));
    await tester.pumpAndSettle();
    expect(find.text('Lease terms are not published yet, so offers cannot be accepted.'), findsOneWidget);
    expect(b.calls, isNot(contains('POST /api/v1/lease-offers/o2/accept')));
  });

  testWidgets('owner confirms the lease and adds a handover record', (tester) async {
    final b = await start(tester, 'owner');
    await bringIntoAccountView(tester, const Key('list-property-link'));
    await tester.tap(find.byKey(const Key('list-property-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pr-leases')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ls-l1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ls-confirm')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('POST /api/v1/leases/l1/confirm'));
    expect(find.textContaining('Confirmed'), findsWidgets);

    await tester.tap(find.byKey(const Key('ls-add-record')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lr-save')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/leases/l1/records')));   // details are required
    await tester.enterText(find.byKey(const Key('lr-body')), 'Keys 1-4 handed over');
    await tester.tap(find.byKey(const Key('lr-save')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/leases/l1/records'], {'kind': 'handover', 'body': 'Keys 1-4 handed over'});
    expect(find.textContaining('Keys 1-4 handed over'), findsOneWidget);
  });
}
