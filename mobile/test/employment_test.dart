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

/// Follows docs/api/openapi tag Employment (IW-094).
class EmploymentBackend {
  final List<String> calls = [];
  final Map<String, Map<String, dynamic>> bodies = {};
  final Map<String, String?> idemKeys = {};
  Map<String, dynamic>? profile;
  String vacancyStatus = 'none';
  String applicationStatus = 'viewed';

  Map<String, dynamic> vacancy() => {
        'id': 'v1', 'number': 'JOB-27-ABC123', 'title': 'Steel fabricator (welder)', 'duties': 'Fabricate and weld structural steel for warehouse projects.',
        'source_locale': 'en', 'skills': [{'code': 'H.01', 'title': 'Welder'}], 'district': {'code': 'LK-12', 'name': 'Gampaha'}, 'town': 'Ja-Ela',
        'work_type': 'on_site', 'shift': 'day', 'employment_type': 'full_time', 'pay': {'min': '85000.00', 'max': '110000.00', 'basis': 'month'},
        'openings': 2, 'requirements': null, 'safety': 'PPE provided.', 'benefits': null, 'no_application_fee': true,
        'employer': {'actor_id': 'e1', 'name': 'Perera Engineering', 'verification': {'scope': 'business'}},
        'published_at': '2027-03-01T00:00:00Z', 'expires_at': '2027-03-31T00:00:00Z',
      };

  Map<String, dynamic> mine() => {...vacancy(), 'status': vacancyStatus, 'staff_note': null, 'applications': {'viewed': 1}};

  Map<String, dynamic> application({String side = 'worker'}) => {
        'id': 'a1', 'number': 'APP-27-XYZ789', 'side': side, 'status': side == 'worker' ? 'submitted' : applicationStatus, 'note': null,
        'shared': {'headline': 'Welder with 6 years of experience', 'skills': [{'code': 'H.01', 'title': 'Welder'}]},
        'applicant': side == 'employer' ? 'Nimal' : null,
        'vacancy': {'id': 'v1', 'number': 'JOB-27-ABC123', 'title': 'Steel fabricator (welder)', 'town': 'Ja-Ela', 'employer': 'Perera Engineering'},
        'timeline': [{'status': 'submitted', 'side': 'worker', 'note': null, 'at': '2027-03-01T00:00:00Z'}],
        'created_at': '2027-03-01T00:00:00Z',
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add('$key${req.url.query.isEmpty ? '' : '?${req.url.query}'}');
        if (req.body.isNotEmpty) {
          bodies[key] = jsonDecode(req.body) as Map<String, dynamic>;
        }
        idemKeys[key] = req.headers['Idempotency-Key'];
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 7, 'modules': {'employment': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
          case 'GET /api/v1/me/policies/pending':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/categories':
            return jsonResponse({'data': [{'code': 'H', 'title': 'Labour', 'children': [{'code': 'H.01', 'title': 'Welder'}, {'code': 'H.02', 'title': 'Fitter'}]}]}, 200);
          case 'GET /api/v1/geo/districts':
            return jsonResponse({'data': [{'code': 'LK-1', 'districts': [{'code': 'LK-12', 'name': {'en': 'Gampaha', 'si': 'ගම්පහ', 'ta': 'கம்பஹா'}, 'open': true}]}]}, 200);
          case 'GET /api/v1/vacancies':
            return jsonResponse({'data': [vacancy()], 'meta': {'page': 1, 'last_page': 1, 'total': 1}}, 200);
          case 'GET /api/v1/vacancies/v1':
            return jsonResponse(vacancy(), 200);
          case 'GET /api/v1/me/worker-profile':
            return jsonResponse({'profile': profile}, 200);
          case 'PUT /api/v1/me/worker-profile':
            final b = jsonDecode(req.body) as Map<String, dynamic>;
            profile = {...b, 'skills': [{'code': 'H.01', 'title': 'Welder'}]};
            return jsonResponse({'profile': profile}, 200);
          case 'POST /api/v1/vacancies/v1/apply':
            return jsonResponse(application(), 201);
          case 'GET /api/v1/job-applications/a1':
            return jsonResponse(application(side: calls.any((c) => c.contains('/me/vacancies')) ? 'employer' : 'worker'), 200);
          case 'POST /api/v1/job-applications/a1/shortlist':
            applicationStatus = 'shortlisted';
            return jsonResponse(application(side: 'employer'), 200);
          case 'GET /api/v1/me/vacancies':
            return jsonResponse({'data': [if (vacancyStatus != 'none') mine()]}, 200);
          case 'POST /api/v1/me/vacancies':
            vacancyStatus = 'draft';
            return jsonResponse(mine(), 201);
          case 'POST /api/v1/me/vacancies/v1/publish':
            vacancyStatus = 'published';
            return jsonResponse(mine(), 200);
          case 'GET /api/v1/me/vacancies/v1/applications':
            return jsonResponse({'data': [application(side: 'employer')]}, 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<EmploymentBackend> start(WidgetTester tester) async {
  // A tall test screen so whole pages are built at once.
  tester.view.physicalSize = const Size(1080, 6000);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
  final b = EmploymentBackend();
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: b.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return b;
}

void main() {
  testWidgets('worker finds a job, creates a private profile and shares only the ticked fields', (tester) async {
    final b = await start(tester);
    await bringIntoView(tester, const Key('jobs-link'));
    await tester.tap(find.byKey(const Key('jobs-link')));
    await tester.pumpAndSettle();
    expect(find.text('Steel fabricator (welder)'), findsOneWidget);
    await tester.tap(find.byKey(const Key('jb-f-type-full_time')));
    await tester.pumpAndSettle();
    expect(b.calls.last, 'GET /api/v1/vacancies?employment_type=full_time');

    await tester.tap(find.byKey(const Key('jb-v-v1')));
    await tester.pumpAndSettle();
    expect(find.text('LKR 85,000.00 – 110,000.00 / month'), findsOneWidget);
    expect(find.byKey(const Key('jb-nofee')), findsOneWidget);

    await tester.tap(find.byKey(const Key('jb-apply')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('jb-need-profile')), findsOneWidget);
    await tester.tap(find.byKey(const Key('jb-create-profile')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('wp-save')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('PUT /api/v1/me/worker-profile'))); // headline is required
    await tester.enterText(find.byKey(const Key('wp-headline')), 'Welder with 6 years of experience');
    await tester.tap(find.byKey(const Key('wp-skill-H.01')));
    await tester.enterText(find.byKey(const Key('wp-experience')), '6');
    await tester.enterText(find.byKey(const Key('wp-qualifications')), 'NVQ Level 4 welding');
    await tester.tap(find.byKey(const Key('wp-save')));
    await tester.pumpAndSettle();
    final p = b.bodies['PUT /api/v1/me/worker-profile']!;
    expect(p['headline'], 'Welder with 6 years of experience');
    expect(p['skills'], ['H.01']);
    expect(p['experience_years'], 6);
    expect(find.byKey(const Key('wp-saved')), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();

    // Default sharing is skills + experience; the worker swaps experience for qualifications.
    await tester.tap(find.byKey(const Key('jb-share-experience_years')));
    await tester.tap(find.byKey(const Key('jb-share-qualifications')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('jb-send')));
    await tester.pumpAndSettle();
    final a = b.bodies['POST /api/v1/vacancies/v1/apply']!;
    expect(a['share'], ['skills', 'qualifications']);
    expect(a.containsKey('note'), isFalse);
    expect(b.idemKeys['POST /api/v1/vacancies/v1/apply'], isNotNull);
    expect(find.text('Sent'), findsWidgets);
  });

  testWidgets('employer creates a vacancy, publishes only after the no-fee confirmation and shortlists', (tester) async {
    final b = await start(tester);
    await bringIntoAccountView(tester, const Key('post-jobs-link'));
    await tester.tap(find.byKey(const Key('post-jobs-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('jv-new')));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('jf-title')), 'Steel fabricator (welder)');
    await tester.enterText(find.byKey(const Key('jf-duties')), 'Fabricate and weld structural steel for warehouse projects.');
    await tester.tap(find.byKey(const Key('jf-skill-H.01')));
    await tester.tap(find.byKey(const Key('jf-district')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gampaha').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('jf-town')), 'Ja-Ela');
    // Pay is required unless negotiable: nothing is sent yet.
    await tester.tap(find.byKey(const Key('jf-save')));
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/me/vacancies')));
    expect(find.text('Enter the pay, or choose negotiable.'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('jf-pay_min')), '85000');
    await tester.tap(find.byKey(const Key('jf-save')));
    await tester.pumpAndSettle();
    final v = b.bodies['POST /api/v1/me/vacancies']!;
    expect(v['district'], 'LK-12');
    expect(v['skills'], ['H.01']);
    expect(v['pay_basis'], 'month');
    expect(v['pay_min'], '85000');
    expect(v['pay_max'], isNull);

    await tester.tap(find.byKey(const Key('jv-publish-v1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('jv-publish-ok'))); // disabled until confirmed
    await tester.pumpAndSettle();
    expect(b.calls, isNot(contains('POST /api/v1/me/vacancies/v1/publish')));
    await tester.tap(find.byKey(const Key('jv-nofee')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('jv-publish-ok')));
    await tester.pumpAndSettle();
    expect(b.bodies['POST /api/v1/me/vacancies/v1/publish'], {'no_application_fee': true});
    expect(find.textContaining('Published'), findsOneWidget);

    await tester.tap(find.byKey(const Key('jv-apps-v1')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('jva-a1')));
    await tester.pumpAndSettle();
    expect(find.text('Applicant: Nimal'), findsOneWidget);
    await tester.tap(find.byKey(const Key('ja-shortlist')));
    await tester.pumpAndSettle();
    expect(b.calls, contains('POST /api/v1/job-applications/a1/shortlist'));
    expect(find.text('Shortlisted'), findsOneWidget);
  });
}
