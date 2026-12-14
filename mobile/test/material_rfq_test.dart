import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/features/materials/material_rfq_screens.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// Follows docs/api/openapi tag Materials, request-for-quotation paths (IW-098).
class RfqBackend {
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  String status = 'none';
  String orderSide = 'customer';
  String lineDelivered = '0';

  Map<String, dynamic> order() => {
        'id': 'o1', 'number': 'MAT-27-QQQ111', 'side': orderSide, 'status': 'confirmed', 'source': 'quote',
        'product': {'id': null, 'name': 'Steel for warehouse roof'}, 'supplier_name': 'Lanka Steel', 'unit': 'lot', 'quantity': '1', 'delivered_qty': '0',
        'unit_price': '486160.00', 'goods_amount': '486160.00', 'fulfilment': 'deliver', 'delivery_fee': '5000.00', 'total': '491160.00',
        'site_district': {'code': 'LK-12', 'name': 'Gampaha'}, 'site_area': 'Ja-Ela', 'needed_by': '2027-03-20', 'note': null, 'reason': null, 'cancelled_by': null,
        'expires_at': null, 'created_at': '2027-03-01T00:00:00Z',
        'rfq': {'id': 'r1', 'number': 'RFQ-27-ABC123', 'site_access': 'Gate 2'},
        'quote': {'version': 2, 'items_total': '487660.00', 'loading_fee': '1500.00', 'discount': '3000.00', 'tax': '0.00', 'tax_note': null, 'delivery_fee': '5000.00',
          'total': '491160.00', 'notes': null},
        'lines': [
          {'id': 'l1', 'line_no': 1, 'description': 'Box bar 1x1 inch', 'offered_spec': 'Lanka Steel 1.6 mm', 'alternative': false, 'unit': 'length',
            'quantity': '120', 'delivered_qty': lineDelivered, 'unit_price': '2450.50', 'line_total': '294060.00'},
        ],
        'deliveries': [if (lineDelivered != '0') {'id': 'd1', 'line_id': 'l1', 'quantity': lineDelivered, 'vehicle': null, 'note': null, 'at': '2027-03-02T00:00:00Z', 'customer_ack_at': null}],
        'issues': [],
      };

  Map<String, dynamic> rfq({String side = 'owner'}) => {
        'id': 'r1', 'number': 'RFQ-27-ABC123', 'title': 'Steel for warehouse roof', 'notes': null, 'source_locale': 'en',
        'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'town': 'Ja-Ela', 'required_by': '2027-03-20', 'fulfilment': 'delivery',
        'alternatives_allowed': true, 'status': status == 'none' ? 'open' : status, 'closes_at': '2027-03-06T00:00:00Z', 'customer': 'Nimal',
        'site_access': side == 'owner' ? 'Gate 2' : null,
        'items': [
          {'id': 'i1', 'line_no': 1, 'category': {'code': 'I.01', 'title': 'Steel bars'}, 'description': 'Box bar 1x1 inch', 'quantity': '120.000', 'unit': 'length'},
          {'id': 'i2', 'line_no': 2, 'category': {'code': 'I.02', 'title': 'Roofing'}, 'description': 'Roofing sheet 0.47 mm', 'quantity': '60.000', 'unit': 'sheet'},
        ],
        'quotes_count': 1, 'accepted_version_id': status == 'awarded' ? 'v2' : null, 'order_id': status == 'awarded' && side == 'owner' ? 'o1' : null, 'created_at': '2027-03-01T00:00:00Z',
      };

  Map<String, dynamic> quote() => {
        'id': 'q1', 'number': 'MQT-27-XYZ789', 'status': status == 'awarded' ? 'accepted' : 'active', 'side': 'customer', 'current_version': 2,
        'supplier': {'name': 'Lanka Steel'}, 'updated_at': '2027-03-01T00:00:00Z',
        'versions': [
          for (final v in [1, 2])
            {
              'id': 'v$v', 'version': v, 'valid_until': '2027-03-15', 'items_total': '487660.00', 'delivery_fee': '5000.00', 'loading_fee': '1500.00',
              'discount': v == 1 ? '1000.00' : '3000.00', 'tax': '0.00', 'tax_note': null, 'total': v == 1 ? '493160.00' : '491160.00', 'fulfilment': 'delivery',
              'available_from': '2027-03-05', 'notes': null, 'created_at': '2027-03-01T00:00:00Z',
              'lines': [
                {'item_id': 'i1', 'available': true, 'quantity': '120.000', 'unit_price': '2450.50', 'line_total': '294060.00', 'offered_spec': null, 'alternative': false},
                {'item_id': 'i2', 'available': false, 'quantity': null, 'unit_price': null, 'line_total': null, 'offered_spec': null, 'alternative': false},
              ],
            },
        ],
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.body.isNotEmpty) {
          bodies[key] = jsonDecode(req.body) as Map<String, dynamic>;
        }
        idemKeys[key] = req.headers['Idempotency-Key'];
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 7, 'modules': {'materials': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
          case 'GET /api/v1/materials':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [{'code': 'I', 'title': 'Materials', 'children': [{'code': 'I.01', 'title': 'Steel bars'}, {'code': 'I.02', 'title': 'Roofing'}]}]}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [{'code': 'LK-1', 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]}]}, 200);
          case 'POST /api/v1/material-rfqs':
            status = 'open';
            return jsonResponse(rfq(), 201);
          case 'GET /api/v1/me/material-rfqs':
            return jsonResponse({'data': [if (status != 'none') rfq()]}, 200);
          case 'GET /api/v1/me/material-rfqs/r1':
            return jsonResponse({...rfq(), 'quotes': [quote()]}, 200);
          case 'POST /api/v1/me/material-rfqs/r1/accept':
            status = 'awarded';
            return jsonResponse(rfq(), 200);
          case 'GET /api/v1/material-orders/o1':
            return jsonResponse(order(), 200);
          case 'POST /api/v1/material-orders/o1/deliveries':
            lineDelivered = bodies[key]!['quantity'] as String;
            return jsonResponse(order(), 200);
          case 'GET /api/v1/material-rfqs/r1':
            return jsonResponse({...rfq(side: 'supplier'), 'my_quote': null}, 200);
          case 'POST /api/v1/material-rfqs/r1/quotes':
            return jsonResponse({...quote(), 'side': 'supplier', 'rfq': rfq(side: 'supplier')}, 201);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<RfqBackend> start(WidgetTester tester) async {
  tester.view.physicalSize = const Size(1080, 6000);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
  final b = RfqBackend();
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('customer sends a multi-line request and accepts the exact latest version', (tester) async {
    final b = await start(tester);
    await bringIntoView(tester, const Key('materials-link'));
    await tester.tap(find.byKey(const Key('materials-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('mat-rfqs')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('rfq-none')), findsOneWidget);
    await tester.tap(find.byKey(const Key('rfq-new')));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('rfq-title')), 'Steel for warehouse roof');
    await tester.tap(find.byKey(const Key('rfq-send')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/material-rfqs')));   // lines and place missing

    await tester.tap(find.byKey(const Key('rfq-line-0-cat')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Steel bars').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('rfq-line-0-desc')), 'Box bar 1x1 inch');
    await tester.enterText(find.byKey(const Key('rfq-line-0-qty')), '120');
    await tester.tap(find.byKey(const Key('rfq-add-line')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rfq-line-1-cat')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Roofing').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('rfq-line-1-desc')), 'Roofing sheet 0.47 mm');
    await tester.enterText(find.byKey(const Key('rfq-line-1-qty')), '60.5');
    await tester.tap(find.byKey(const Key('rfq-district')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gampaha').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('rfq-town')), 'Ja-Ela');
    await tester.tap(find.byKey(const Key('rfq-alt')));
    await tester.enterText(find.byKey(const Key('rfq-site')), 'Gate 2');
    await tester.tap(find.byKey(const Key('rfq-send')));
    await tester.pumpAndSettle();
    final body = b.bodies['POST /api/v1/material-rfqs']!;
    expect(body['items'], [
      {'category': 'I.01', 'description': 'Box bar 1x1 inch', 'quantity': '120', 'unit': 'piece'},
      {'category': 'I.02', 'description': 'Roofing sheet 0.47 mm', 'quantity': '60.5', 'unit': 'piece'},
    ]);
    expect(body['district'], 'LK-12');
    expect(body['alternatives_allowed'], true);
    expect(body['site_access'], 'Gate 2');
    expect(b.idemKeys['POST /api/v1/material-rfqs'], isNotNull);

    await tester.tap(find.byKey(const Key('rfq-r1')));
    await tester.pumpAndSettle();
    expect(find.text('Total: LKR 491,160.00'), findsOneWidget);   // latest version shown
    await tester.tap(find.byKey(const Key('mq-accept-q1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('mq-accept-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/me/material-rfqs/r1/accept'], {'version_id': 'v2'});
    // The accepted quote is a confirmed order: the app goes straight to it, with the quoted lines and breakdown.
    expect(find.byKey(const Key('mat-order')), findsOneWidget);
    expect(find.byKey(const Key('mat-line-l1')), findsOneWidget);
    expect(find.textContaining('0 of 120 length handed over'), findsOneWidget);
    expect(find.byKey(const Key('mat-breakdown')), findsOneWidget);
    // Nothing handed over yet: no problem report, and no site note on the customer side.
    expect(find.byKey(const Key('mat-issue')), findsNothing);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.textContaining('Supplier chosen'), findsOneWidget);
    expect(find.byKey(const Key('rfq-order')), findsOneWidget);
  });

  testWidgets('supplier records a delivery against a quoted line', (tester) async {
    final b = await start(tester);
    b.status = 'awarded';
    b.orderSide = 'supplier';
    await bringIntoView(tester, const Key('materials-link'));
    await tester.tap(find.byKey(const Key('materials-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('mat-rfqs')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rfq-r1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rfq-order')));
    await tester.pumpAndSettle();
    expect(find.text('Gate 2'), findsOneWidget);   // site note for the accepted supplier
    await tester.tap(find.byKey(const Key('mat-deliver')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('del-line')), findsOneWidget);
    await tester.enterText(find.byKey(const Key('del-qty')), '60');
    await tester.tap(find.byKey(const Key('del-save')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/material-orders/o1/deliveries'], {'quantity': '60', 'line_id': 'l1'});
    expect(find.textContaining('60 of 120 length handed over'), findsOneWidget);
    expect(find.text('#1 Box bar 1x1 inch: 60 length'), findsOneWidget);
  });

  testWidgets('supplier answers every line; totals are left to the server', (tester) async {
    final b = await start(tester);
    Navigator.of(tester.element(find.byType(Scaffold).first)).push(MaterialPageRoute<void>(builder: (_) => const SupplierRfqScreen(actorId: 'a1', rfqId: 'r1')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('rfqs-site')), findsNothing);   // private until accepted
    await tester.tap(find.byKey(const Key('mq-send')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/material-rfqs/r1/quotes')));   // prices missing
    await tester.enterText(find.byKey(const Key('mqa-i1-price')), '2450.50');
    await tester.tap(find.byKey(const Key('mqa-i2-avail')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('mq-delivery')), '5000');
    await tester.tap(find.byKey(const Key('mq-send')));
    await tester.pumpAndSettle();
    final q = b.bodies['POST /api/v1/material-rfqs/r1/quotes']!;
    expect(q['lines'], [
      {'item_id': 'i1', 'available': true, 'quantity': '120.000', 'unit_price': '2450.50', 'offered_spec': null, 'alternative': false},
      {'item_id': 'i2', 'available': false, 'offered_spec': null},
    ]);
    expect(q['delivery_fee'], '5000');
    expect(q.containsKey('total'), isFalse);
  });
}
