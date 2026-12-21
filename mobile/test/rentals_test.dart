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

/// Follows docs/api/openapi tag Rentals (IW-091).
class RentalBackend {
  RentalBackend({this.provider = false});

  final bool provider;
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  String status = 'requested';
  final List<Map<String, dynamic>> records = [];

  Map<String, dynamic> item() => {
        'id': 'i1', 'title': 'Welding machine 300A', 'description': 'Inverter welder with cables.', 'source_locale': 'en',
        'category': {'code': 'G.12', 'title': 'Welding machines'}, 'brand': 'Lincoln', 'model': null, 'specs': null, 'condition': 'good',
        'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'area': 'Kadawatha', 'delivery': true, 'operator': 'optional',
        'rates': {'day': '2500.00', 'week': '14000.00', 'month': null, 'hour': null}, 'deposit': '10000.00',
        'charges_note': 'Late return: one day rate per day.', 'min_days': 1,
        'provider': {'actor_id': 'p1', 'name': 'Perera Hire', 'verification': {'scope': ['business_registration']}},
      };

  Map<String, dynamic> booking() => {
        'id': 'b1', 'number': 'RNT-26-ABC123', 'side': provider ? 'provider' : 'customer', 'status': status,
        'item': {'id': 'i1', 'title': 'Welding machine 300A'}, 'provider_name': 'Perera Hire', 'quantity': 1,
        'start_date': '2026-12-20', 'end_date': '2026-12-22', 'proposed_start': null, 'proposed_end': null, 'extension_end': null,
        'delivery': true, 'with_operator': false, 'site_district': {'code': 'LK-12', 'name': 'Gampaha'}, 'site_area': 'Ja-Ela',
        'purpose': 'Gate frame', 'site_access': null, 'rates': {'day': '2500.00'}, 'rental_amount': '7500.00', 'deposit_amount': '10000.00',
        'charges_note': null, 'deposit_received': null, 'deposit_returned': null, 'decline_reason': null, 'cancelled_by': null,
        'expires_at': null, 'created_at': '2026-12-07T10:00:00Z', 'units': status == 'requested' ? [] : ['W-01'], 'records': records, 'charges': [],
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
            return jsonResponse({'version': 5, 'modules': {'rentals': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [
                {'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []},
              ],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [
              {'code': 'G', 'title': 'Equipment rental', 'children': [{'code': 'G.12', 'title': 'Welding machines'}]},
            ]}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [
              {'code': 'LK-1', 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]},
            ]}, 200);
          case 'GET /api/v1/rentals':
            return jsonResponse({'data': [item()], 'meta': {'page': 1, 'last_page': 1, 'total': 1}}, 200);
          case 'GET /api/v1/rentals/i1':
            return jsonResponse(item(), 200);
          case 'GET /api/v1/rentals/i1/price':
            return jsonResponse({'days': 1, 'unit_amount': '2500.00', 'rental_amount': '2500.00', 'deposit_amount': '10000.00', 'available_units': 2}, 200);
          case 'POST /api/v1/rentals/i1/bookings':
            return jsonResponse(booking(), 201);
          case 'GET /api/v1/rental-bookings/b1':
            return jsonResponse(booking(), 200);
          case 'GET /api/v1/rental-bookings':
            return jsonResponse({'data': [booking()]}, 200);
          case 'POST /api/v1/rental-bookings/b1/accept':
            status = 'confirmed';
            return jsonResponse(booking(), 200);
          case 'POST /api/v1/rental-bookings/b1/handover':
            status = 'active';
            records.add({'kind': 'handover', 'units': ['W-01'], 'condition_note': bodies[key]!['condition_note'], 'customer_ack_at': null});
            return jsonResponse(booking(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<RentalBackend> start(WidgetTester tester, {bool provider = false}) async {
  final b = RentalBackend(provider: provider);
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('customer finds equipment, sees price and deposit first, then sends a booking request', (tester) async {
    final b = await start(tester);
    await bringIntoView(tester, const Key('rentals-link'));
    await tester.tap(find.byKey(const Key('rentals-link')));
    await tester.pumpAndSettle();
    expect(find.text('Welding machine 300A'), findsOneWidget);
    expect(find.textContaining('Perera Hire'), findsOneWidget);

    await tester.tap(find.byKey(const Key('rent-item-i1')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('rent-rates')), findsOneWidget);
    expect(find.textContaining('LKR 2,500.00 / day'), findsWidgets);
    expect(find.text('Late return: one day rate per day.'), findsOneWidget);

    // Sending without dates or purpose sends nothing.
    await tester.ensureVisible(find.byKey(const Key('rent-submit')));
    await tester.tap(find.byKey(const Key('rent-submit')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/rentals/i1/bookings')));

    await tester.ensureVisible(find.byKey(const Key('rent-start')));
    await tester.tap(find.byKey(const Key('rent-start')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rent-end')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(b.calls, contains('GET /api/v1/rentals/i1/price'));
    expect(find.byKey(const Key('rent-price')), findsOneWidget);
    expect(find.textContaining('LKR 10,000.00'), findsWidgets);

    await tester.ensureVisible(find.byKey(const Key('rent-purpose')));
    await tester.enterText(find.byKey(const Key('rent-purpose')), 'Welding a gate frame on site');
    await tester.ensureVisible(find.byKey(const Key('rent-submit')));
    await tester.tap(find.byKey(const Key('rent-submit')));
    await tester.pumpAndSettle();

    final body = b.bodies['POST /api/v1/rentals/i1/bookings']!;
    expect(body['quantity'], 1);
    expect(body['site_district'], 'LK-12');
    expect(body['purpose'], 'Welding a gate frame on site');
    expect(body['start_date'], isA<String>());
    expect(b.idemKeys['POST /api/v1/rentals/i1/bookings'], isNotNull);
    expect(find.byKey(const Key('rent-booking')), findsOneWidget);
    expect(find.text('Waiting for provider'), findsOneWidget);
  });

  testWidgets('provider accepts a request and records the handover', (tester) async {
    final b = await start(tester, provider: true);
    await bringIntoAccountView(tester, const Key('my-rentals-link'));
    await tester.tap(find.byKey(const Key('my-rentals-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rent-b-b1')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('rent-accept')));
    await tester.pumpAndSettle();
    expect(b.idemKeys['POST /api/v1/rental-bookings/b1/accept'], isNotNull);
    expect(find.text('Confirmed'), findsOneWidget);
    expect(find.text('W-01'), findsOneWidget);

    await tester.tap(find.byKey(const Key('rent-handover')));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('rec-save'))); // the test screen is short (800x600)
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rec-save'))); // condition is required
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/rental-bookings/b1/handover')));
    await tester.ensureVisible(find.byKey(const Key('rec-condition_note')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('rec-condition_note')), 'Working, minor scratches');
    await tester.ensureVisible(find.byKey(const Key('rec-deposit_received')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('rec-deposit_received')), '10000');
    await tester.ensureVisible(find.byKey(const Key('rec-save')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('rec-save')));
    await tester.pumpAndSettle();

    expect(b.bodies['POST /api/v1/rental-bookings/b1/handover'], {'condition_note': 'Working, minor scratches', 'deposit_received': '10000'});
    expect(find.text('With customer'), findsOneWidget);
    expect(find.text('Handover'), findsOneWidget);
  });
}
