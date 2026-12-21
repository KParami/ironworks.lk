import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/features/rentals/rental_common.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// Follows docs/api/openapi tag Labour (IW-092).
class LabourBackend {
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  final String today = ymd(colomboToday());
  String status = 'open';
  String offerStatus = 'active';
  String review = 'pending';
  bool offered = false;
  bool recorded = false;
  bool changePending = false;
  bool offline = false;
  final List<Map<String, dynamic>> incidents = [];

  Map<String, dynamic> request({bool mine = true}) => {
        'id': 'r1', 'number': 'LAB-26-ABC123', 'mine': mine, 'title': 'Welders for warehouse roof', 'description': 'Truss fabrication on site.',
        'source_locale': 'en', 'positions': [{'skill': 'H.01', 'title': 'Welders', 'quantity': 2}],
        'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'area': 'Ja-Ela', 'start_date': today, 'end_date': today, 'hours': '8.00–17.00',
        'facilities': null, 'safety': 'Helmets provided.', 'budget_day_rate': null, 'status': status, 'expires_at': '2026-12-20T00:00:00Z',
        'created_at': '2026-12-08T10:00:00Z', if (mine) 'hidden_reason': null, if (mine) 'offer_count': 1,
      };

  Map<String, dynamic> offer() => {
        'id': 'o1', 'request_id': 'r1', 'status': offerStatus, 'day_total': '8500.50', 'total': '8500.50', 'terms': 'Wages weekly.', 'valid_until': today,
        'provider': {'actor_id': 'p1', 'name': 'Perera Labour', 'verification': {'scope': 'business'}},
        'workers': [{'worker_id': 'w1', 'name': 'Sunil', 'skill': 'H.01', 'skill_title': 'Welders', 'experience_years': 6, 'day_rate': '4500.00',
            'certificates': [{'name': 'NVQ Level 3', 'issuer': 'TVEC', 'expires_on': null, 'expired': false, 'checked': false},
              {'name': 'Working at height', 'issuer': null, 'expires_on': '2026-01-01', 'expired': true, 'checked': false}]},
          {'worker_id': 'w2', 'name': 'Nimal', 'skill': 'H.01', 'skill_title': 'Welders', 'experience_years': null, 'day_rate': '4000.50'}],
      };

  Map<String, dynamic> attendance() => {
        'id': 'd1', 'work_date': today, 'status': 'present', 'check_in': '08:00', 'check_out': '19:00', 'overtime_hours': '2.00', 'overtime_approved': review == 'confirmed',
        'note': null, 'review': review, 'customer_note': null, 'revision': 1, 'history': [],
      };

  Map<String, dynamic> work({bool mine = true}) => {
        'request': request(mine: mine), 'offer': offer(),
        'assignments': [{'id': 'as1', 'worker': 'Sunil', 'skill': 'H.01', 'skill_title': 'Welders', 'start_date': today, 'end_date': today, 'day_rate': '4500.00',
          'overtime_rate': '700.00', 'released': false, 'release_reason': null, 'attendance': [if (recorded) attendance()]}],
        'remaining': {'H.01': status == 'open' ? 1 : 0},
        'changes': [if (changePending) change('pending')],
        'timesheet': {'rows': [{'assignment_id': 'as1', 'worker': 'Sunil', 'skill': 'H.01', 'day_rate': '4500.00', 'overtime_rate': '700.00',
          'days': review == 'confirmed' ? '1' : '0', 'overtime_hours': review == 'confirmed' ? '2' : '0', 'amount': review == 'confirmed' ? '5900.00' : '0.00',
          'pending_days': recorded && review == 'pending' ? 1 : 0, 'disputed_days': 0}], 'total': review == 'confirmed' ? '5900.00' : '0.00'},
      };

  Map<String, dynamic> change(String st) => {
        'id': 'c1', 'assignment_id': 'as1', 'kind': 'replacement', 'proposed_by': 'provider', 'status': st, 'new_worker': 'Kamal', 'from_date': today,
        'new_end_date': null, 'reason': 'Sunil is sick', 'decision_note': null, 'created_at': '2026-12-14T03:00:00Z', 'decided_at': null,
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
            return jsonResponse({'version': 6, 'modules': {'labour': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [{'code': 'H', 'title': 'Labour', 'children': [{'code': 'H.01', 'title': 'Welders'}, {'code': 'H.05', 'title': 'Masons'}]}]}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [{'code': 'LK-1', 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]}]}, 200);
          case 'GET /api/v1/labour-requests':
            return jsonResponse({'data': [request()]}, 200);
          case 'POST /api/v1/labour-requests':
            return jsonResponse(request(), 201);
          case 'GET /api/v1/labour-requests/r1':
            return jsonResponse({...request(), 'offers': [offer()]}, 200);
          case 'POST /api/v1/labour-offers/o1/accept':
            status = bodies[key]?['keep_open'] == true ? 'open' : 'awarded';
            offerStatus = 'accepted';
            return jsonResponse(offer(), 200);
          case 'GET /api/v1/labour-requests/r1/work':
            return jsonResponse(work(mine: !offered), 200);
          case 'POST /api/v1/labour-requests/r1/finish':
            status = 'awarded';
            return jsonResponse(request(), 200);
          case 'POST /api/v1/labour-requests/r1/site-code':
            return jsonResponse({'code': '482913', 'work_date': today}, 200);
          case 'GET /api/v1/labour-requests/r1/incidents':
            return jsonResponse({'data': incidents}, 200);
          case 'POST /api/v1/labour-requests/r1/incidents':
            final i = {'id': 'i1', 'request_id': 'r1', 'reported_by': 'customer', ...bodies[key]!, 'created_at': '2026-12-14T03:00:00Z'};
            incidents.add(i);
            return jsonResponse(i, 201);
          case 'POST /api/v1/labour-changes/c1/approve':
            changePending = false;
            return jsonResponse(change('approved'), 200);
          case 'POST /api/v1/labour-assignments/as1/changes':
            return jsonResponse({...change('pending'), 'proposed_by': 'provider'}, 201);
          case 'POST /api/v1/labour-attendance/d1/confirm':
            review = 'confirmed';
            return jsonResponse(attendance(), 200);
          case 'GET /api/v1/labour-feed':
            return jsonResponse({'data': [request(mine: false)]}, 200);
          case 'GET /api/v1/me/labour-offers':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/me/labour-workers':
            return jsonResponse({'data': [
              {'id': 'w1', 'name': 'Sunil', 'skills': [{'code': 'H.01', 'title': 'Welders'}], 'experience_years': 6, 'district': 'LK-12', 'day_rate': '4500.00',
                'overtime_rate': '700.00', 'notes': null, 'active': true},
              {'id': 'w3', 'name': 'Ruwan', 'skills': [{'code': 'H.05', 'title': 'Masons'}], 'experience_years': 2, 'district': 'LK-12', 'day_rate': '4000.00',
                'overtime_rate': null, 'notes': null, 'active': true},
            ]}, 200);
          case 'GET /api/v1/labour-requests/r1/as-provider':
            return jsonResponse({...request(mine: false), 'my_offer': offered ? offer() : null}, 200);
          case 'PUT /api/v1/labour-requests/r1/offer':
            offered = true;
            return jsonResponse(offer(), 200);
          case 'POST /api/v1/labour-assignments/as1/attendance':
            if (offline) {
              throw http.ClientException('no network');
            }
            recorded = true;
            return jsonResponse(attendance(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<LabourBackend> start(WidgetTester tester) async {
  final b = LabourBackend();
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('customer requests workers with district and dates only', (tester) async {
    // Tall view: the form now has more fields, so the whole form stays built.
    tester.view.physicalSize = const Size(1080, 6000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    await bringIntoView(tester, const Key('labour-link'));
    await tester.tap(find.byKey(const Key('labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-new')));
    await tester.pumpAndSettle();

    // Fill from top to bottom (the list only scrolls down in bringIntoView).
    await tester.enterText(find.byKey(const Key('lr-title')), 'Welders for warehouse roof');
    await tester.enterText(find.byKey(const Key('lr-description')), 'Truss fabrication on site in Ja-Ela.');
    await bringIntoView(tester, const Key('lr-skill-0'));
    await tester.tap(find.byKey(const Key('lr-skill-0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Welders').last);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lr-plus-0')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lr-district'));
    await tester.tap(find.byKey(const Key('lr-district')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gampaha').last);
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lr-start'));
    await tester.tap(find.byKey(const Key('lr-start')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lr-end'));
    await tester.tap(find.byKey(const Key('lr-end')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();

    // Nothing is sent while the form is incomplete (working hours still empty).
    await bringIntoView(tester, const Key('lr-save'));
    await tester.tap(find.byKey(const Key('lr-save')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/labour-requests')));

    await tester.ensureVisible(find.byKey(const Key('lr-hours')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('lr-hours')), '8.00–17.00');
    for (final k in const ['lr-shift-night', 'lr-prov-meals', 'lr-prov-transport', 'lr-urgent']) {
      await bringIntoView(tester, Key(k));
      await tester.tap(find.byKey(Key(k)));
      await tester.pumpAndSettle();
    }
    await tester.ensureVisible(find.byKey(const Key('lr-save')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lr-save')));
    await tester.pumpAndSettle();

    final body = b.bodies['POST /api/v1/labour-requests']!;
    expect(body['positions'], [{'skill': 'H.01', 'quantity': 2}]);
    expect(body['shift'], 'night');
    expect(body['urgent'], isTrue);
    expect(body['long_term'], isFalse);
    expect(body['provides'], ['transport', 'meals']);
    expect(body['district'], 'LK-12');
    expect(body['start_date'], b.today);
    expect(body['end_date'], b.today);
    expect(body.containsKey('phone'), isFalse);
    expect(b.idemKeys['POST /api/v1/labour-requests'], isNotNull);
    expect(find.byKey(const Key('lab-request')), findsOneWidget);
  });

  testWidgets('customer compares, accepts and confirms a day with overtime', (tester) async {
    // Tall view: the offer card now also lists stated certificates, so the whole page stays built.
    tester.view.physicalSize = const Size(1080, 6000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    await bringIntoView(tester, const Key('labour-link'));
    await tester.tap(find.byKey(const Key('labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-r-r1')));
    await tester.pumpAndSettle();
    expect(find.text('Perera Labour'), findsOneWidget);
    expect(find.text('Total for all days: LKR 8,500.50'), findsOneWidget);
    expect(find.text('• Sunil — Welders · 6 yrs · LKR 4,500.00'), findsOneWidget);

    await bringIntoView(tester, const Key('lab-accept-o1'));
    await tester.tap(find.byKey(const Key('lab-accept-o1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-accept-ok')));
    await tester.pumpAndSettle();
    expect(b.idemKeys['POST /api/v1/labour-offers/o1/accept'], isNotNull);
    expect(find.text('Workers booked'), findsOneWidget);

    b.recorded = true;
    await bringIntoView(tester, const Key('lab-work'));
    await tester.tap(find.byKey(const Key('lab-work')));
    await tester.pumpAndSettle();
    expect(find.text('Waiting for customer · 08:00–19:00'), findsOneWidget);
    await tester.tap(find.byKey(const Key('day-ok-d1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('day-approve-ot')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('day-confirm-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/labour-attendance/d1/confirm'], {'approve_overtime': true});
    await bringIntoView(tester, const Key('sheet-total'));
    expect(find.text('Total confirmed: LKR 5,900.00'), findsOneWidget);
  });

  testWidgets('provider offers a skill-matching worker and records a day', (tester) async {
    final b = await start(tester);
    await bringIntoAccountView(tester, const Key('supply-labour-link'));
    await tester.tap(find.byKey(const Key('supply-labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-f-r1')));
    await tester.pumpAndSettle();
    // Only workers with the requested skill are offered; the mason is not listed.
    expect(find.byKey(const Key('lab-pick-H.01-w1')), findsOneWidget);
    expect(find.text('Ruwan'), findsNothing);
    await bringIntoView(tester, const Key('lab-pick-H.01-w1'));
    await tester.tap(find.byKey(const Key('lab-pick-H.01-w1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('lab-rate-w1')), '4600');
    // The customer accepts straight away in this fake backend, so the page reloads showing the accepted offer.
    b.offerStatus = 'accepted';
    b.status = 'awarded';
    await bringIntoView(tester, const Key('lab-submit'));
    await tester.tap(find.byKey(const Key('lab-submit')));
    await tester.pumpAndSettle();
    final body = b.bodies['PUT /api/v1/labour-requests/r1/offer']!;
    expect(body['workers'], [{'worker_id': 'w1', 'skill': 'H.01', 'day_rate': '4600'}]);
    expect(body['valid_until'], b.today);
    expect(find.text('Your offer: Accepted'), findsOneWidget);

    await bringIntoView(tester, const Key('lab-prov-work'));
    await tester.tap(find.byKey(const Key('lab-prov-work')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('day-add-as1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('day-in')), '8am');
    await tester.tap(find.byKey(const Key('day-save')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('day-problem')), findsOneWidget);
    expect(b.calls, isNot(contains('POST /api/v1/labour-assignments/as1/attendance')));
    await tester.enterText(find.byKey(const Key('day-in')), '08:00');
    await tester.enterText(find.byKey(const Key('day-out')), '19:00');
    await tester.enterText(find.byKey(const Key('day-ot')), '2');
    await tester.tap(find.byKey(const Key('day-save')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/labour-assignments/as1/attendance'],
        {'work_date': b.today, 'status': 'present', 'check_in': '08:00', 'check_out': '19:00', 'overtime_hours': '2'});
  });

  testWidgets('customer keeps looking, finishes hiring, shares the site code, approves a change and reports an incident', (tester) async {
    tester.view.physicalSize = const Size(1080, 6000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    await bringIntoView(tester, const Key('labour-link'));
    await tester.tap(find.byKey(const Key('labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-r-r1')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lab-accept-o1'));
    await tester.tap(find.byKey(const Key('lab-accept-o1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-keep-open')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-accept-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/labour-offers/o1/accept'], {'keep_open': true});
    // Still open for the remaining worker; cancelling is no longer offered once someone is hired.
    expect(find.byKey(const Key('lab-partial')), findsOneWidget);
    expect(find.byKey(const Key('lab-cancel')), findsNothing);

    b.changePending = true;
    await bringIntoView(tester, const Key('lab-work'));
    await tester.tap(find.byKey(const Key('lab-work')));
    await tester.pumpAndSettle();
    expect(find.text('Still needed: 1 worker(s)'), findsOneWidget);
    await tester.tap(find.byKey(const Key('lab-site-code')));
    await tester.pumpAndSettle();
    expect(find.text('482913'), findsOneWidget);
    await tester.tap(find.text('Close'));
    await tester.pumpAndSettle();

    expect(find.text('Sunil → Kamal from ${b.today}'), findsOneWidget);
    await bringIntoView(tester, const Key('ch-ok-c1'));
    await tester.tap(find.byKey(const Key('ch-ok-c1')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('POST /api/v1/labour-changes/c1/approve'));
    expect(find.byKey(const Key('ch-c1')), findsNothing);

    await bringIntoView(tester, const Key('inc-report'));
    await tester.tap(find.byKey(const Key('inc-report')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('inc-what')), 'short');
    await tester.tap(find.byKey(const Key('inc-ok')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/labour-requests/r1/incidents')));
    await bringIntoView(tester, const Key('inc-report'));
    await tester.tap(find.byKey(const Key('inc-report')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('inc-what')), 'A worker slipped on the scaffold ladder.');
    await tester.tap(find.byKey(const Key('inc-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/labour-requests/r1/incidents'],
        {'kind': 'near_miss', 'occurred_on': b.today, 'description': 'A worker slipped on the scaffold ladder.'});
    expect(find.byKey(const Key('inc-i1')), findsOneWidget);

    await tester.pageBack();
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lab-finish'));
    await tester.tap(find.byKey(const Key('lab-finish')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('POST /api/v1/labour-requests/r1/finish'));
    expect(find.byKey(const Key('lab-partial')), findsNothing);
  });

  testWidgets('provider enters the site code and proposes an extension', (tester) async {
    tester.view.physicalSize = const Size(1080, 6000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    b.offered = true;
    b.offerStatus = 'accepted';
    b.status = 'awarded';
    await bringIntoAccountView(tester, const Key('supply-labour-link'));
    await tester.tap(find.byKey(const Key('supply-labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-f-r1')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lab-prov-work'));
    await tester.tap(find.byKey(const Key('lab-prov-work')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('lab-site-code')), findsNothing);
    expect(find.byKey(const Key('as-remove-as1')), findsNothing);

    await tester.tap(find.byKey(const Key('day-add-as1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('day-code')), '12345');
    await tester.tap(find.byKey(const Key('day-save')));
    await tester.pumpAndSettle();
    expect(find.text('The site code has 6 digits.'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('day-code')), '482913');
    await tester.tap(find.byKey(const Key('day-save')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/labour-assignments/as1/attendance']!['site_code'], '482913');

    await bringIntoView(tester, const Key('as-extend-as1'));
    await tester.tap(find.byKey(const Key('as-extend-as1')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('ask-text')), 'Roof needs one more day');
    await tester.tap(find.byKey(const Key('ask-ok')));
    await tester.pumpAndSettle();
    final body = b.bodies['POST /api/v1/labour-assignments/as1/changes']!;
    expect(body['kind'], 'extension');
    expect(body['reason'], 'Roof needs one more day');
    expect(body['new_end_date'], ymd(DateTime.parse(b.today).add(const Duration(days: 1))));
  });

  testWidgets('customer sees stated certificates as not checked', (tester) async {
    await start(tester);
    await bringIntoView(tester, const Key('labour-link'));
    await tester.tap(find.byKey(const Key('labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-r-r1')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lab-certs-w1'));
    expect(find.text('Certificates (stated by provider, not checked): NVQ Level 3 (TVEC), Working at height — expired'), findsOneWidget);
  });

  testWidgets('provider records a day offline, it waits on the phone and is sent with the device time', (tester) async {
    tester.view.physicalSize = const Size(1080, 6000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final b = await start(tester);
    b.offered = true;
    b.offerStatus = 'accepted';
    b.status = 'awarded';
    await bringIntoAccountView(tester, const Key('supply-labour-link'));
    await tester.tap(find.byKey(const Key('supply-labour-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('lab-f-r1')));
    await tester.pumpAndSettle();
    await bringIntoView(tester, const Key('lab-prov-work'));
    await tester.tap(find.byKey(const Key('lab-prov-work')));
    await tester.pumpAndSettle();

    b.offline = true;
    await tester.tap(find.byKey(const Key('day-add-as1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('day-in')), '08:00');
    await tester.enterText(find.byKey(const Key('day-code')), '482913');
    await tester.tap(find.byKey(const Key('day-save')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('lab-notice')), findsOneWidget);
    expect(find.text('Waiting to send: 1'), findsOneWidget);
    expect(find.byKey(Key('lab-q-as1|${b.today}')), findsOneWidget);
    expect(b.recorded, isFalse);

    // Still offline: nothing is lost.
    await tester.tap(find.byKey(const Key('lab-q-send')));
    await tester.pumpAndSettle();
    expect(find.text('Still no connection. Try again later.'), findsOneWidget);
    expect(find.text('Waiting to send: 1'), findsOneWidget);

    b.offline = false;
    await tester.tap(find.byKey(const Key('lab-q-send')));
    await tester.pumpAndSettle();
    final body = b.bodies['POST /api/v1/labour-assignments/as1/attendance']!;
    expect(body['work_date'], b.today);
    expect(body['check_in'], '08:00');
    expect(DateTime.tryParse(body['device_recorded_at'] as String), isNotNull);
    // A site code cannot be checked offline, and no location is ever queued.
    expect(body.containsKey('site_code'), isFalse);
    expect(body.containsKey('location'), isFalse);
    expect(find.byKey(const Key('lab-queue')), findsNothing);
    expect(find.text('1 saved day(s) sent.'), findsOneWidget);
  });
}
