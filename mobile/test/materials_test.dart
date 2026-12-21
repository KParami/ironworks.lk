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

/// Follows docs/api/openapi tag Materials (IW-093).
class MaterialsBackend {
  MaterialsBackend({this.supplier = false});

  final bool supplier;
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  String status = 'placed';
  String delivered = '0';
  List<String>? compareIds;

  Map<String, dynamic> product() => {
        'id': 'p1', 'name': 'Steel box bar 1x1 inch', 'description': 'Mild steel box bar, 20 ft lengths.', 'source_locale': 'en',
        'category': {'code': 'I.01', 'title': 'Steel'}, 'brand': 'Lanwa', 'sku': null, 'attributes': {'thickness': '1.6 mm'}, 'unit': 'length',
        'pricing': 'fixed', 'price': '2450.50', 'min_order': '2', 'stock_status': 'in_stock', 'available': '97.5',
        'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'area': null, 'collect': true, 'delivery_fee': '1500.00', 'delivery_note': null,
        'supplier': {'actor_id': 's1', 'name': 'Silva Steel', 'verification': null},
      };

  Map<String, dynamic> product2() => {
        ...product(), 'id': 'p2', 'name': 'Heavy box bar 1x1 inch', 'brand': null, 'pricing': 'quote', 'price': null, 'stock_status': 'ask', 'delivery_fee': null,
        'supplier': {'actor_id': 's2', 'name': 'Perera Hardware', 'verification': null},
      };

  Map<String, dynamic> order() => {
        'id': 'o1', 'number': 'MAT-26-ABC123', 'side': supplier ? 'supplier' : 'customer', 'status': status,
        'product': {'id': 'p1', 'name': 'Steel box bar 1x1 inch'}, 'supplier_name': 'Silva Steel', 'unit': 'length',
        'quantity': '3', 'delivered_qty': delivered, 'unit_price': '2450.50', 'goods_amount': '7351.50', 'fulfilment': 'deliver',
        'delivery_fee': '1500.00', 'total': '8851.50', 'site_district': {'code': 'LK-12', 'name': 'Gampaha'}, 'site_area': null,
        'needed_by': null, 'note': null, 'reason': null, 'cancelled_by': null, 'expires_at': null, 'created_at': '2026-12-08T10:00:00Z',
        'deliveries': [if (delivered != '0') {'id': 'd1', 'quantity': delivered, 'vehicle': null, 'note': null, 'at': '2026-12-08T12:00:00Z', 'customer_ack_at': null}],
        'issues': [],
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
            return jsonResponse({'version': 6, 'modules': {'materials': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [{'code': 'I', 'title': 'Building materials', 'children': [{'code': 'I.01', 'title': 'Steel'}]}]}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [{'code': 'LK-1', 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]}]}, 200);
          case 'GET /api/v1/materials':
            return jsonResponse({'data': [product(), product2()], 'meta': {'page': 1, 'last_page': 1, 'total': 2}}, 200);
          case 'GET /api/v1/materials/compare':
            compareIds = req.url.queryParametersAll['ids[]'];
            return jsonResponse({'data': [
              {...product(), 'supplier': {...product()['supplier'] as Map, 'completed_orders': 12}},
              {...product2(), 'supplier': {...product2()['supplier'] as Map, 'completed_orders': 0}},
            ]}, 200);
          case 'GET /api/v1/materials/p1':
            return jsonResponse(product(), 200);
          case 'POST /api/v1/materials/p1/orders':
            return jsonResponse(order(), 201);
          case 'GET /api/v1/material-orders':
            return jsonResponse({'data': [order()]}, 200);
          case 'GET /api/v1/material-orders/o1':
            return jsonResponse(order(), 200);
          case 'POST /api/v1/material-orders/o1/confirm':
            status = 'confirmed';
            return jsonResponse(order(), 200);
          case 'POST /api/v1/material-orders/o1/deliveries':
            delivered = bodies[key]!['quantity'] as String;
            if (delivered == '3') {
              status = 'delivered';
            }
            return jsonResponse(order(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<MaterialsBackend> start(WidgetTester tester, {bool supplier = false}) async {
  final b = MaterialsBackend(supplier: supplier);
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('customer sees price, total with delivery and places an order', (tester) async {
    final b = await start(tester);
    await bringIntoView(tester, const Key('materials-link'));
    await tester.tap(find.byKey(const Key('materials-link')));
    await tester.pumpAndSettle();
    expect(find.text('Steel box bar 1x1 inch'), findsOneWidget);

    await tester.tap(find.byKey(const Key('mat-item-p1')));
    await tester.pumpAndSettle();
    expect(find.text('LKR 2,450.50 / length'), findsOneWidget);
    expect(find.text('1.6 mm'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('mat-qty')), '3');
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('mat-fulfil')));
    await tester.tap(find.text('Deliver to my site'));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('mat-total')));
    expect(find.text('Goods: LKR 7,351.50'), findsOneWidget);
    expect(find.text('Delivery: LKR 1,500.00'), findsOneWidget);
    expect(find.text('Total: LKR 8,851.50'), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('mat-submit')));
    await tester.tap(find.byKey(const Key('mat-submit')));
    await tester.pumpAndSettle();
    final body = b.bodies['POST /api/v1/materials/p1/orders']!;
    expect(body['quantity'], '3');
    expect(body['fulfilment'], 'deliver');
    expect(body['site_district'], 'LK-12');
    expect(b.idemKeys['POST /api/v1/materials/p1/orders'], isNotNull);
    expect(find.byKey(const Key('mat-order')), findsOneWidget);
    expect(find.text('Waiting for supplier'), findsOneWidget);
  });

  testWidgets('supplier confirms and records goods handed over', (tester) async {
    final b = await start(tester, supplier: true);
    await bringIntoAccountView(tester, const Key('my-material-orders-link'));
    await tester.tap(find.byKey(const Key('my-material-orders-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('mat-o-o1')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('mat-confirm')));
    await tester.pumpAndSettle();
    expect(b.idemKeys['POST /api/v1/material-orders/o1/confirm'], isNotNull);
    expect(find.text('Confirmed'), findsOneWidget);

    await bringIntoView(tester, const Key('mat-deliver'));
    await tester.tap(find.byKey(const Key('mat-deliver')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('del-qty')), 'x');
    await tester.tap(find.byKey(const Key('del-save')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/material-orders/o1/deliveries')));
    await tester.enterText(find.byKey(const Key('del-qty')), '3');
    await tester.tap(find.byKey(const Key('del-save')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/material-orders/o1/deliveries'], {'quantity': '3'});
    expect(find.text('Handed over'), findsOneWidget);
  });

  testWidgets('customer ticks two products and compares them side by side', (tester) async {
    tester.view.physicalSize = const Size(1080, 4000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    await bringIntoView(tester, const Key('materials-link'));
    await tester.tap(find.byKey(const Key('materials-link')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('mat-compare')), findsNothing);
    await tester.tap(find.byKey(const Key('mat-cmp-p1')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('mat-compare')), findsNothing);   // one is not enough
    await tester.tap(find.byKey(const Key('mat-cmp-p2')));
    await tester.pumpAndSettle();
    expect(find.text('Compare (2)'), findsOneWidget);
    await tester.tap(find.byKey(const Key('mat-compare')));
    await tester.pumpAndSettle();
    expect(b.compareIds, ['p1', 'p2']);
    expect(find.byKey(const Key('mat-compare-table')), findsOneWidget);
    expect(find.text('Lanwa'), findsOneWidget);
    expect(find.text('LKR 1,500.00'), findsOneWidget);
    expect(find.text('12'), findsOneWidget);
    expect(find.text('Perera Hardware'), findsOneWidget);
  });
}
