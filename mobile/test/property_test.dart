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

/// Follows docs/api/openapi tag Property (IW-081).
class PropertyBackend {
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  String viewingStatus = 'proposed';
  String listingStatus = 'draft';
  bool inquired = false;
  bool twoResults = false;
  List<Map<String, dynamic>> saved = [];

  Map<String, dynamic> listing() => {
        'id': 'l1', 'number': 'PRP-27-ABC123', 'category': {'code': 'J.01', 'title': 'Warehouse rent'}, 'for_rent': true, 'for_lease': true,
        'lister': 'owner', 'title': 'Warehouse near Ja-Ela', 'description': 'Clear-span warehouse with two loading bays.', 'source_locale': 'en',
        'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'town': 'Ja-Ela', 'approx_point': {'lat': 7.09, 'lng': 79.99, 'approximate': true},
        'floor_area': '12000.00', 'area_unit': 'sqft', 'land_area': null, 'land_unit': null, 'clear_height_m': '9.50', 'road_width_ft': null,
        'truck_access': true, 'loading_docks': 2, 'floor_capacity': null, 'three_phase': true, 'power_kva': 100, 'water': true, 'security': false,
        'fire_safety': null, 'parking': 4, 'office': true, 'toilets': 2, 'condition': 'good', 'permitted_uses': null, 'accessibility': null,
        'available_from': '2027-03-15', 'occupancy': 'available',
        'price': {'period': 'month', 'rent': '450000.00', 'deposit': '900000.00', 'advance': null, 'service_charge': null, 'utilities': null,
          'taxes_note': null, 'min_lease_months': 12, 'notice_days': null, 'renewal_terms': null, 'upfront_known': '900000.00'},
        'owner': {'actor_id': 'o1', 'name': 'Perera Holdings', 'verification': {'scope': 'business'}},
        'published_at': '2027-03-01T00:00:00Z', 'confirmed_at': '2027-03-01T00:00:00Z',
      };

  Map<String, dynamic> inquiry() => {
        'id': 'q1', 'number': 'PIQ-27-XYZ789', 'side': 'seeker', 'status': 'open', 'purpose': 'lease', 'area_needed': null, 'move_in': null,
        'duration_months': 24, 'budget': null, 'intended_use': 'Storage of steel sections', 'message': null, 'decline_reason': null,
        'address_shared': false, 'created_at': '2027-03-01T00:00:00Z',
        'listing': {'id': 'l1', 'number': 'PRP-27-ABC123', 'title': 'Warehouse near Ja-Ela', 'town': 'Ja-Ela', 'owner': 'Perera Holdings'},
        'viewings': [
          {'id': 'v1', 'status': viewingStatus, 'starts_at': '2099-03-05T08:30:00Z', 'ends_at': '2099-03-05T09:30:00Z', 'local': '2099-03-05 14:00–15:00',
            'previous_start': null, 'proposed_by': 'owner', 'cancelled_by': null, 'cancel_reason': null},
        ],
        'exact_address': viewingStatus == 'confirmed' ? 'No. 12, Industrial Road, Ja-Ela' : null,
      };

  Map<String, dynamic> mine() => {...listing(), 'status': listingStatus, 'staff_note': null, 'exact_address': 'No. 12', 'exact_point': null,
        'exclusive_viewings': true, 'expires_at': null, 'open_inquiries': 0};

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add('$key${req.url.query.isEmpty ? '' : '?${req.url.query}'}');
        if (req.body.isNotEmpty) {
          bodies[key] = jsonDecode(req.body) as Map<String, dynamic>;
        }
        idemKeys[key] = req.headers['Idempotency-Key'];
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 7, 'modules': {'property': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
          case 'GET /api/v1/me/property-favorites':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [{'code': 'J', 'title': 'Industrial property', 'children': [{'code': 'J.01', 'title': 'Warehouse rent'}, {'code': 'J.03', 'title': 'Factory rental'}]}]}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [{'code': 'LK-1', 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]}]}, 200);
          case 'GET /api/v1/properties':
            return jsonResponse({'data': [listing(), if (twoResults) {...listing(), 'id': 'l2', 'title': 'Workshop in Kadawatha', 'town': 'Kadawatha'}],
              'meta': {'page': 1, 'last_page': 1, 'total': 1}}, 200);
          case 'GET /api/v1/properties/compare':
            return jsonResponse({'data': [listing(), {...listing(), 'id': 'l2', 'title': 'Workshop in Kadawatha', 'town': 'Kadawatha', 'three_phase': false}]}, 200);
          case 'GET /api/v1/me/saved-searches':
            return jsonResponse({'data': saved}, 200);
          case 'POST /api/v1/me/saved-searches':
            final body = jsonDecode(req.body) as Map<String, dynamic>;
            saved = [{'id': 's1', 'name': body['name'], 'filters': body['filters'], 'alerts': true, 'last_alert_at': null, 'created_at': '2027-03-01T00:00:00Z'}];
            return jsonResponse(saved.first, 201);
          case 'PATCH /api/v1/me/saved-searches/s1':
            saved = [{...saved.first, 'alerts': (jsonDecode(req.body) as Map)['alerts']}];
            return jsonResponse(saved.first, 200);
          case 'DELETE /api/v1/me/saved-searches/s1':
            saved = [];
            return http.Response('', 204);
          case 'GET /api/v1/properties/l1':
            return jsonResponse(listing(), 200);
          case 'POST /api/v1/properties/l1/inquiries':
            inquired = true;
            return jsonResponse(inquiry(), 201);
          case 'GET /api/v1/property-inquiries/q1':
            return jsonResponse(inquiry(), 200);
          case 'POST /api/v1/property-viewings/v1/confirm':
            viewingStatus = 'confirmed';
            return jsonResponse(inquiry()['viewings'][0] as Object, 200);
          case 'GET /api/v1/me/property-listings':
            return jsonResponse({'data': [if (listingStatus != 'none') mine()]}, 200);
          case 'POST /api/v1/me/property-listings':
            listingStatus = 'draft';
            return jsonResponse(mine(), 201);
          case 'POST /api/v1/me/property-listings/l1/submit':
            listingStatus = 'submitted';
            return jsonResponse(mine(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<PropertyBackend> start(WidgetTester tester, {String listingStatus = 'draft'}) async {
  final b = PropertyBackend()..listingStatus = listingStatus;
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

/// Scrolls the current page up until the widget is built and visible (bringIntoView only scrolls down).
Future<void> scrollUp(WidgetTester tester, Key key) async {
  await tester.scrollUntilVisible(find.byKey(key), -200, scrollable: find.byType(Scrollable).first);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('seeker filters, asks the owner and sees the address only after confirming a viewing', (tester) async {
    final b = await start(tester);
    await bringIntoView(tester, const Key('property-link'));
    await tester.tap(find.byKey(const Key('property-link')));
    await tester.pumpAndSettle();
    expect(find.text('Warehouse near Ja-Ela'), findsOneWidget);
    await tester.tap(find.byKey(const Key('pr-f-purpose-lease')));
    await tester.pumpAndSettle();
    expect(b.calls.last, 'GET /api/v1/properties?purpose=lease');

    await tester.tap(find.byKey(const Key('pr-l-l1')));
    await tester.pumpAndSettle();
    expect(find.text('LKR 450,000.00 / month'), findsOneWidget);
    expect(find.textContaining('Industrial Road'), findsNothing);

    await bringIntoView(tester, const Key('pr-ask'));
    await tester.tap(find.byKey(const Key('pr-ask')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pi-lease')));
    await bringIntoView(tester, const Key('pi-duration_months'));
    await tester.enterText(find.byKey(const Key('pi-duration_months')), '24');
    await bringIntoView(tester, const Key('pi-send'));
    await tester.tap(find.byKey(const Key('pi-send')));
    await tester.pumpAndSettle();
    expect(b.inquired, isFalse); // intended use is required
    await scrollUp(tester, const Key('pi-intended_use'));
    await tester.enterText(find.byKey(const Key('pi-intended_use')), 'Storage of steel sections');
    await bringIntoView(tester, const Key('pi-send'));
    await tester.tap(find.byKey(const Key('pi-send')));
    await tester.pumpAndSettle();
    final body = b.bodies['POST /api/v1/properties/l1/inquiries']!;
    expect(body['purpose'], 'lease');
    expect(body['intended_use'], 'Storage of steel sections');
    expect(body['duration_months'], 24);
    expect(b.idemKeys['POST /api/v1/properties/l1/inquiries'], isNotNull);

    expect(find.text('Exact address not shared yet'), findsOneWidget);
    await bringIntoView(tester, const Key('pv-confirm-v1'));
    await tester.tap(find.byKey(const Key('pv-confirm-v1')));
    await tester.pumpAndSettle();
    await tester.drag(find.byKey(const Key('pq-page')), const Offset(0, 600));
    await tester.pumpAndSettle();
    expect(find.text('No. 12, Industrial Road, Ja-Ela'), findsOneWidget);
  });

  testWidgets('owner creates a listing with a private address and sends it for review', (tester) async {
    // A tall test screen so the whole (long) form is built at once and no scrolling back up is needed.
    tester.view.physicalSize = const Size(1080, 9000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester, listingStatus: 'none');
    await bringIntoAccountView(tester, const Key('list-property-link'));
    await tester.tap(find.byKey(const Key('list-property-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pr-new')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('pf-category')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Warehouse rent').last);
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('pf-title'));
    await tester.enterText(find.byKey(const Key('pf-title')), 'Warehouse near Ja-Ela');
    await tester.enterText(find.byKey(const Key('pf-description')), 'Clear-span warehouse with two loading bays.');
    await bringIntoView(tester, const Key('pf-district'));
    await tester.tap(find.byKey(const Key('pf-district')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gampaha').last);
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('pf-town'));
    await tester.enterText(find.byKey(const Key('pf-town')), 'Ja-Ela');
    await tester.enterText(find.byKey(const Key('pf-exact_address')), 'No. 12, Industrial Road, Ja-Ela');
    await bringIntoView(tester, const Key('pf-floor_area'));
    await tester.enterText(find.byKey(const Key('pf-floor_area')), '12000');
    await bringIntoView(tester, const Key('pf-three_phase'));
    await tester.tap(find.byKey(const Key('pf-three_phase')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('pf-available'));
    await tester.tap(find.byKey(const Key('pf-available')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();

    // Rent is required unless negotiable: nothing is sent yet.
    await bringIntoView(tester, const Key('pf-save'));
    await tester.tap(find.byKey(const Key('pf-save')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/me/property-listings')));
    await tester.enterText(find.byKey(const Key('pf-rent')), '450000');
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pf-save')));
    await tester.pumpAndSettle();

    final body = b.bodies['POST /api/v1/me/property-listings']!;
    expect(body['category'], 'J.01');
    expect(body['district'], 'LK-12');
    expect(body['exact_address'], 'No. 12, Industrial Road, Ja-Ela');
    expect(body['three_phase'], true);
    expect(body['price_period'], 'month');
    expect(body['rent'], '450000');
    expect(body['deposit'], isNull); // unknown costs are left empty, never invented

    await tester.tap(find.byKey(const Key('pr-submit-l1')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('POST /api/v1/me/property-listings/l1/submit'));
    expect(find.textContaining('Waiting for review'), findsOneWidget);
  });

  testWidgets('save a search, reuse it from the saved list, and compare two places', (tester) async {
    tester.view.physicalSize = const Size(1080, 4000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    b.twoResults = true;
    await bringIntoView(tester, const Key('property-link'));
    await tester.tap(find.byKey(const Key('property-link')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('pr-save-search')), findsNothing);   // no filters yet

    await tester.tap(find.byKey(const Key('pr-f-purpose-rent')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pr-f-3ph')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pr-save-search')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('ask-text')), 'Rent with power');
    await tester.tap(find.byKey(const Key('ask-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/me/saved-searches'], {'name': 'Rent with power', 'alerts': true, 'filters': {'purpose': 'rent', 'three_phase': '1'}});

    // Clear the filters, then bring them back from the saved list.
    await tester.tap(find.byKey(const Key('pr-f-purpose-')));
    await tester.tap(find.byKey(const Key('pr-f-3ph')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pr-saved')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ps-alerts-s1')));
    await tester.pumpAndSettle();
    expect(b.bodies['PATCH /api/v1/me/saved-searches/s1'], {'alerts': false});
    await tester.tap(find.text('Rent with power'));
    await tester.pumpAndSettle();
    expect(b.calls.last, 'GET /api/v1/properties?purpose=rent&three_phase=1');

    // Compare appears once two are ticked.
    expect(find.byKey(const Key('pr-compare')), findsNothing);
    await tester.tap(find.byKey(const Key('pr-cmp-l1')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('pr-compare')), findsNothing);
    await tester.tap(find.byKey(const Key('pr-cmp-l2')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pr-compare')));
    await tester.pumpAndSettle();
    expect(Uri.decodeQueryComponent(b.calls.last), 'GET /api/v1/properties/compare?ids[]=l1&ids[]=l2');
    expect(find.byKey(const Key('pc-table')), findsOneWidget);
    expect(find.text('Workshop in Kadawatha'), findsOneWidget);
  });
}
