import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/home_sections.dart';
import 'package:ironworks_app/core/remote_config.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status, {Map<String, String> headers = const {}}) => http.Response.bytes(
    utf8.encode(jsonEncode(body)), status,
    headers: {'content-type': 'application/json; charset=utf-8', ...headers});

Map<String, dynamic> configBody({
  int version = 1,
  bool maintenance = false,
  String minAndroid = '0.1.0',
  bool announcement = false,
}) =>
    {
      'version': version,
      'schema_version': 1,
      'min_app_version': {'android': minAndroid, 'ios': '0.1.0'},
      'maintenance': {
        'enabled': maintenance,
        'message': {'en': 'Back at 6 am', 'si': 'පෙ.ව. 6 ට නැවත', 'ta': 'காலை 6 மணிக்கு'},
      },
      'announcement': {
        'enabled': announcement,
        'text': {'en': 'New steel prices this week', 'si': 'මෙම සතියේ නව වානේ මිල', 'ta': 'இந்த வாரம் புதிய எஃகு விலைகள்'},
      },
      'flags': {'business_accounts': true, 'file_uploads': false},
      'limits': {'max_upload_mb': 20},
      'theme': {},
      'home_sections': [],
    };

/// Backend whose /config answer the test can change; also serves /me for a signed-in start.
class ConfigBackend {
  Map<String, dynamic>? config = configBody();
  bool offline = false;
  final List<String?> etagsSent = [];

  MockClient client() => MockClient((req) async {
        if (offline) {
          throw http.ClientException('offline');
        }
        if (req.url.path == '/api/v1/config') {
          etagsSent.add(req.headers['If-None-Match']);
          final etag = '"cfg-${config!['version']}-${config!['maintenance']['enabled']}"';
          if (req.headers['If-None-Match'] == etag) {
            return http.Response('', 304, headers: {'etag': etag});
          }
          return jsonResponse(config!, 200, headers: {'etag': etag});
        }
        if (req.url.path == '/api/v1/me') {
          return jsonResponse({
            'id': 'u1',
            'preferred_locale': 'en',
            'status': 'active',
            'phone_masked': '+9470*****01',
            'actors': [],
          }, 200);
        }
        if (req.url.path == '/api/v1/me/invitations') {
          return jsonResponse({'data': []}, 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<AppState> start(WidgetTester tester, ConfigBackend backend, {Map<String, Object> prefs = const {'iw_locale': 'en'}, bool signedIn = false}) async {
  SharedPreferences.setMockInitialValues(prefs);
  final tokens = MemoryTokenStore();
  if (signedIn) {
    await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  }
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()));
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return state;
}

void main() {
  test('parsing is defensive: wrong types fall back, unknown fields are ignored', () {
    expect(RemoteConfig.tryParse({'hello': 1}), isNull);
    final c = RemoteConfig.tryParse({
      'version': 3,
      'min_app_version': {'android': 'not-a-version'},
      'maintenance': {'enabled': 'yes', 'message': {'en': 'x', 'fr': 'ignored', 'si': 5}},
      'flags': {'a': true, 'b': 'true'},
      'limits': {'max_upload_mb': 999},
      'script': 'alert(1)',
    })!;
    expect(c.version, 3);
    expect(c.minAndroid, '0.0.0');
    expect(c.maintenance, isFalse);
    expect(c.maintenanceMessage, {'en': 'x'});
    expect(c.flags, {'a': true});
    expect(c.maxUploadMb, 20);
    final d = RemoteConfig.tryParse({'version': 1, 'districts_open': ['LK-11', 'LK-12', 'Colombo', 7]})!;
    expect(d.openDistricts, ['LK-11', 'LK-12']);
  });

  test('module switches per mode, with fallback to v1 flags', () {
    final c = RemoteConfig.tryParse({
      'version': 4,
      'modules': {
        'rentals': {'customer': false, 'provider': true, 'min_app_version': '0.0.0'},
        'broken': {'customer': 'yes'},
      },
      'flags': {'jobs': true},
    })!;
    expect(c.moduleOn('rentals', 'customer'), isFalse);
    expect(c.moduleOn('rentals', 'provider'), isTrue);
    expect(c.moduleOn('broken', 'customer', fallback: false), isFalse);
    expect(c.moduleOn('jobs', 'provider'), isTrue); // older server: flags only
  });

  testWidgets('create-business button is hidden when the admin switches business accounts off', (tester) async {
    final backend = ConfigBackend()
      ..config = {
        ...configBody(),
        'modules': {
          'business_accounts': {'customer': false, 'provider': false, 'min_app_version': '0.0.0'},
        },
      };
    await start(tester, backend, signedIn: true);
    expect(find.byKey(const Key('customer-home')), findsOneWidget);
    await openAccount(tester);
    expect(find.byKey(const Key('account-page')), findsOneWidget);
    expect(find.byKey(const Key('create-business-button')), findsNothing);
  });

  test('version comparison and forced update rule', () {
    expect(compareVersions('0.1.0', '0.1.0'), 0);
    expect(compareVersions('0.1.0', '0.2.0'), -1);
    expect(compareVersions('1.10.0', '1.9.9'), 1);
    final c = RemoteConfig.tryParse(configBody(minAndroid: '2.0.0'))!;
    expect(c.updateRequired('0.1.0', TargetPlatform.android), isTrue);
    expect(c.updateRequired('0.1.0', TargetPlatform.iOS), isFalse);
  });

  testWidgets('maintenance from the server shows the message; retry continues when it is over', (tester) async {
    final backend = ConfigBackend()..config = configBody(maintenance: true);
    await start(tester, backend, prefs: {'iw_locale': 'si'});
    expect(find.byKey(const Key('maintenance-screen')), findsOneWidget);
    expect(find.text('පෙ.ව. 6 ට නැවත'), findsOneWidget);

    backend.config = configBody(version: 2, maintenance: false);
    await tester.tap(find.byKey(const Key('maintenance-retry')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('maintenance-screen')), findsNothing);
    expect(find.byKey(const Key('phone-field')), findsOneWidget);
  });

  testWidgets('an app older than the minimum version must update', (tester) async {
    final backend = ConfigBackend()..config = configBody(minAndroid: '9.0.0');
    await start(tester, backend);
    expect(find.byKey(const Key('update-required-screen')), findsOneWidget);
  });

  testWidgets('offline start uses the last valid config saved on the phone', (tester) async {
    final backend = ConfigBackend()..offline = true;
    await start(tester, backend, prefs: {
      'iw_locale': 'en',
      'iw_config_body': jsonEncode(configBody(maintenance: true)),
      'iw_config_etag': '"old"',
    });
    expect(find.byKey(const Key('maintenance-screen')), findsOneWidget);
    expect(find.text('Back at 6 am'), findsOneWidget);
  });

  testWidgets('revalidates with the saved ETag (304 keeps the cached settings)', (tester) async {
    final backend = ConfigBackend();
    final state = await start(tester, backend);
    expect(backend.etagsSent.last, isNull); // first download
    await state.refreshConfig();
    expect(backend.etagsSent.last, '"cfg-1-false"');
    expect(state.config.version, 1);
  });

  testWidgets('announcement appears on Home in the chosen language', (tester) async {
    final backend = ConfigBackend()..config = configBody(announcement: true);
    await start(tester, backend, signedIn: true);
    expect(find.byKey(const Key('announcement')), findsOneWidget);
    expect(find.text('New steel prices this week'), findsOneWidget);
  });

  test('home sections: unknown types, unknown actions and dates are handled safely', () {
    final list = HomeSection.parseList([
      {'id': 'a', 'type': 'webview', 'title': {'en': 'x'}},
      {'id': 'b', 'type': 'quick_actions', 'title': {'en': 'Go'}, 'actions': ['post_job', 'https://evil.example', 'rm -rf']},
      {'id': 'c', 'type': 'quick_actions', 'title': {'en': 'Nothing'}, 'actions': ['javascript:alert(1)']},
      {'id': 'd', 'type': 'banner', 'title': {'en': 'B'}, 'action': 'open_url'},
      {'id': 'e', 'type': 'text', 'title': {'en': 'Later'}, 'start_at': '2999-01-01T00:00:00Z'},
      'not a map',
    ]);
    expect(list.map((s) => s.id), ['b', 'd', 'e']);
    expect(list[0].actions, ['post_job']);
    expect(list[1].action, isNull);
    expect(list[2].visibleAt(DateTime.now()), isFalse);
  });

  testWidgets('configured Home sections appear and their buttons open in-app destinations', (tester) async {
    final backend = ConfigBackend()
      ..config = {
        ...configBody(),
        'home': {
          'customer': [
            {'id': 'start', 'type': 'quick_actions', 'title': {'en': 'What do you need?'}, 'actions': ['post_job', 'find_providers']},
            {'id': 'promo', 'type': 'announcement', 'style': 'success', 'title': {'en': 'Welcome offer'}, 'body': {'en': 'Free listing this month'}},
          ],
          'provider': [],
        },
        'theme': {
          'light': {'primary': '#123456', 'on_primary': '#FFFFFF', 'secondary': '#8F4A1C', 'on_secondary': '#FFFFFF',
            'background': '#F7F4F0', 'on_background': '#1F2A37', 'surface': '#FFFFFF', 'on_surface': '#1F2A37'},
        },
      };
    await start(tester, backend, signedIn: true);
    expect(find.text('What do you need?'), findsOneWidget);
    expect(find.byKey(const Key('section-promo')), findsOneWidget);
    expect(find.text('Free listing this month'), findsOneWidget);

    final ctx = tester.element(find.byKey(const Key('customer-home')));
    expect(Theme.of(ctx).colorScheme.primary, const Color(0xFF123456));

    await tester.tap(find.byKey(const Key('action-post_job')));
    await tester.pumpAndSettle();
    expect(find.text('Post a job or request.'), findsOneWidget); // Post tab, Customer Mode hint
  });
}
