import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/document_picker.dart';
import 'package:ironworks_app/core/link_opener.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/features/ads/ads_common.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

final png = base64Decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

class FakePicker implements DocumentPicker {
  String mime = 'image/png';

  @override
  Future<PickedDocument?> pick({required int maxBytes}) async => PickedDocument.fromList(name: 'banner.png', mime: mime, data: png);
}

class FakeLinks implements LinkOpener {
  final List<String> opened = [];

  @override
  Future<bool> open(String url) async {
    opened.add(url);
    return true;
  }
}

/// Follows docs/api/openapi: /ads, /ads/{id}/creative, /ads/{id}/events, /ad-placements, /ad-campaigns….
class AdsBackend {
  AdsBackend({this.advertising = true, this.noAds = false});

  final bool advertising;
  final bool noAds; // advertising on, but no approved and paid advert yet
  final List<String> calls = [];
  final List<Map<String, dynamic>> events = [];
  final Map<String, String?> eventAuth = {};
  Map<String, dynamic>? created;
  final List<String?> actorHeaders = [];
  String status = 'draft';
  bool hasImage = false;

  Map<String, dynamic> campaign() => {
        'id': 'c1', 'number': 'AD-2026-ABC123', 'placement': 'home_banner_app', 'title': created?['title'] ?? 'Gates',
        'headline': created?['headline'] ?? {'en': 'Strong gates', 'si': '', 'ta': ''}, 'body': {'en': '', 'si': '', 'ta': ''},
        'link_url': 'https://example.test', 'districts': [], 'start_on': '2026-12-07', 'end_on': '2026-12-13', 'price': '7000.00',
        'status': status, 'free': false, 'has_creative': hasImage, 'invoice_id': status == 'awaiting_payment' ? 'i1' : null, 'message': null,
        'stats': {'impressions': 12, 'clicks': 3},
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.url.path.contains('/ad-')) {
          actorHeaders.add(req.headers['X-Actor-Id']);
        }
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 4, 'modules': {
              'advertising': {'customer': advertising, 'provider': advertising, 'min_app_version': '0.0.0'},
              'file_uploads': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'},
            }}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [{'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []}],
            }, 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/ads' when noAds:
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/ads':
            return jsonResponse({'data': [
              {'campaign_id': 'c9', 'sponsored': true, 'headline': req.url.queryParameters['locale'] == 'si' ? 'ශක්තිමත් ගේට්ටු' : 'Strong steel gates', 'body': 'Made in Gampaha',
                'link_url': 'https://example.test/gates', 'image_url': 'http://x/api/v1/ads/c9/creative', 'width': 1200, 'height': 400},
              {'campaign_id': 'c8', 'sponsored': false, 'headline': 'Not labelled', 'body': '', 'link_url': null, 'image_url': '', 'width': 1200, 'height': 400},
            ]}, 200);
          case 'GET /api/v1/ads/c9/creative':
          case 'GET /api/v1/ads/c8/creative':
            return http.Response.bytes(png, 200, headers: {'content-type': 'image/jpeg'});
          case 'POST /api/v1/ads/c9/events':
            events.add(jsonDecode(req.body) as Map<String, dynamic>);
            eventAuth['${events.length}'] = req.headers['Authorization'];
            return http.Response('', 204);
          case 'GET /api/v1/ad-placements':
            return jsonResponse({'data': [
              {'code': 'home_banner_app', 'name': {'en': 'App home banner', 'si': 'යෙදුම් බැනරය', 'ta': 'App பதாகை'}, 'surface': 'app', 'slots': 3, 'price_per_day': '1000.00', 'image_width': 1200, 'image_height': 400, 'for_sale': true},
              {'code': 'home_banner_web', 'name': {'en': 'Website banner', 'si': '', 'ta': ''}, 'surface': 'web', 'slots': 3, 'price_per_day': null, 'image_width': 1600, 'image_height': 400, 'for_sale': false},
            ], 'rules': {'min_days': 3, 'max_days': 30, 'max_open_campaigns': 5, 'discount_from_days': 7, 'discount_percent': 10, 'terms': {'en': 'No false claims.', 'si': '', 'ta': ''}}}, 200);
          case 'GET /api/v1/ad-campaigns':
            return jsonResponse({'data': created == null ? [] : [campaign()]}, 200);
          case 'POST /api/v1/ad-campaigns':
            created = jsonDecode(req.body) as Map<String, dynamic>;
            return jsonResponse(campaign(), 201);
          case 'GET /api/v1/ad-campaigns/c1':
            return jsonResponse(campaign(), 200);
          case 'POST /api/v1/files/upload-intents':
            return jsonResponse({'file': {'id': 'f7', 'state': 'pending_upload'}, 'upload_url': 'http://test/api/v1/files/f7/content?signature=x', 'method': 'PUT', 'expires_at': '2026-12-07T10:00:00Z'}, 201);
          case 'PUT /api/v1/files/f7/content':
            return jsonResponse({'id': 'f7', 'state': 'quarantined'}, 200);
          case 'PUT /api/v1/ad-campaigns/c1/creative':
            hasImage = (jsonDecode(req.body) as Map)['file_id'] == 'f7';
            return jsonResponse(campaign(), 200);
          case 'POST /api/v1/ad-campaigns/c1/submit':
            status = 'submitted';
            return jsonResponse(campaign(), 200);
          case 'PUT /api/v1/ad-campaigns/c1/paused':
            status = (jsonDecode(req.body) as Map)['paused'] == true ? 'paused' : 'active';
            return jsonResponse(campaign(), 200);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<({AppState state, FakeLinks links})> start(WidgetTester tester, AdsBackend backend, {String locale = 'en'}) async {
  SharedPreferences.setMockInitialValues({'iw_locale': locale});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final links = FakeLinks();
  final state = await AppState.create(
      tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()), picker: FakePicker(), links: links);
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  return (state: state, links: links);
}

Future<void> type(WidgetTester tester, String key, String text) async {
  await tester.ensureVisible(find.byKey(Key(key)));
  await tester.pumpAndSettle();
  await tester.enterText(find.byKey(Key(key)), text);
}

/// The whole form stays built, so every message can be found even when scrolled away.
void seeText(String text) => expect(find.text(text), findsOneWidget);

void main() {
  test('price estimate uses whole cents and only https links are safe', () {
    expect(adPrice('1000.50', 3).net, '3001.50');
    expect(adPrice('0.10', 7).net, '0.70');
    // Same rounding as the server: 10% of 7 × 333.35 = 233.345 → 233.35 off.
    final d = adPrice('333.35', 7, discountFromDays: 7, discountPercent: 10);
    expect((d.net, d.discount), ('2100.10', '233.35'));
    expect(adPrice('1000', 6, discountFromDays: 7, discountPercent: 10).discount, '0.00');
    expect(LinkOpener.isSafe('https://example.test/x'), isTrue);
    expect(LinkOpener.isSafe('http://example.test'), isFalse);
    expect(LinkOpener.isSafe('javascript:alert(1)'), isFalse);
    expect(LinkOpener.isSafe('intent://x'), isFalse);
  });

  testWidgets('home shows only sponsored-labelled adverts, counts a view and a tap, opens https link', (tester) async {
    final backend = AdsBackend();
    final app = await start(tester, backend);
    expect(find.byKey(const Key('sponsored-home_banner_app')), findsOneWidget);
    expect(find.text('Sponsored'), findsOneWidget);
    expect(find.text('Strong steel gates'), findsOneWidget);
    expect(find.text('Not labelled'), findsNothing); // an item without the sponsored flag is never shown
    expect(backend.events, [{'type': 'impression'}]);
    expect(backend.eventAuth['1'], isNull); // counting sends no sign-in
    await tester.ensureVisible(find.byKey(const Key('ad-c9')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ad-c9')));
    await tester.pumpAndSettle();
    expect(backend.events.last, {'type': 'click'});
    expect(app.links.opened, ['https://example.test/gates']);
  });

  testWidgets('Sinhala reader gets the Sinhala headline and label', (tester) async {
    await start(tester, AdsBackend(), locale: 'si');
    expect(find.text('අනුග්‍රහය'), findsOneWidget);
    expect(find.text('ශක්තිමත් ගේට්ටු'), findsOneWidget);
  });

  testWidgets('no live advert yet: our own "Your advert here" notice, never labelled Sponsored', (tester) async {
    await start(tester, AdsBackend(noAds: true));
    expect(find.byKey(const Key('ad-house')), findsOneWidget);
    expect(find.text('Your advert here'), findsOneWidget);
    expect(find.text('Sponsored'), findsNothing);
    expect(find.byKey(const Key('sponsored-home_banner_app')), findsNothing);
  });

  testWidgets('no live advert yet: Sinhala notice', (tester) async {
    await start(tester, AdsBackend(noAds: true), locale: 'si');
    expect(find.text('ඔබේ දැන්වීම මෙතන'), findsOneWidget);
  });

  testWidgets('no live advert yet: Tamil notice', (tester) async {
    await start(tester, AdsBackend(noAds: true), locale: 'ta');
    expect(find.text('உங்கள் விளம்பரம் இங்கே'), findsOneWidget);
  });

  testWidgets('advertising switched off: no adverts fetched and no advertise link', (tester) async {
    final backend = AdsBackend(advertising: false);
    await start(tester, backend);
    expect(backend.calls.where((c) => c.startsWith('GET /api/v1/ads')), isEmpty);
    expect(find.byKey(const Key('sponsored-home_banner_app')), findsNothing);
    expect(find.byKey(const Key('ad-house')), findsNothing); // switched off means no notice either
    await openAccount(tester);
    expect(find.byKey(const Key('account-page')), findsOneWidget);
    expect(find.byKey(const Key('advertise-link')), findsNothing);
  });

  testWidgets('advertiser creates a draft, adds an image and sends it for review', (tester) async {
    final backend = AdsBackend();
    await start(tester, backend);
    await bringIntoAccountView(tester, const Key('advertise-link'));
    await tester.tap(find.byKey(const Key('advertise-link')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('ads-empty')), findsOneWidget);
    await tester.tap(find.byKey(const Key('ad-new')));
    await tester.pumpAndSettle();
    // Only places that are for sale are offered; 7 days × LKR 1,000 with the staff's 10% discount from 7 days.
    expect(find.text('Website banner'), findsNothing);
    expect(find.textContaining('6,300.00'), findsOneWidget);
    expect(find.textContaining('700.00'), findsOneWidget);
    expect(find.byKey(const Key('ad-discount-rule')), findsOneWidget);
    expect(find.text('No false claims.'), findsOneWidget);
    expect(find.text('Length: 3 to 30 days'), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('ad-save')));
    await tester.tap(find.byKey(const Key('ad-save')));
    await tester.pumpAndSettle();
    expect(backend.created, isNull);
    seeText('Enter a name.');
    await type(tester, 'ad-title', 'Gate promo');
    await type(tester, 'ad-headline-en', 'Strong <b>gates</b>');
    await type(tester, 'ad-link', 'http://example.test');
    await tester.ensureVisible(find.byKey(const Key('ad-save')));
    await tester.tap(find.byKey(const Key('ad-save')));
    await tester.pumpAndSettle();
    seeText('Enter a full address starting with https://');
    seeText('The characters < and > are not allowed.');
    expect(backend.created, isNull);

    await type(tester, 'ad-headline-en', 'Strong gates');
    await type(tester, 'ad-link', 'https://example.test');
    await tester.ensureVisible(find.byKey(const Key('ad-save')));
    await tester.tap(find.byKey(const Key('ad-save')));
    await tester.pumpAndSettle();
    expect(backend.created!['placement'], 'home_banner_app');
    expect(backend.created!['headline'], {'en': 'Strong gates', 'si': '', 'ta': ''});
    expect(backend.created!['districts'], isEmpty);
    expect(find.text('Draft'), findsOneWidget);

    // Send is disabled until an image is added.
    expect(tester.widget<FilledButton>(find.byKey(const Key('ad-submit'))).onPressed, isNull);
    await tester.ensureVisible(find.byKey(const Key('ad-image')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ad-image')));
    await tester.pumpAndSettle();
    expect(backend.hasImage, isTrue);
    await tester.ensureVisible(find.byKey(const Key('ad-submit')));
    await tester.tap(find.byKey(const Key('ad-submit')));
    await tester.pumpAndSettle();
    expect(find.text('Waiting for review'), findsWidgets);
    expect(backend.actorHeaders.every((h) => h == 'a1'), isTrue);
  });

  testWidgets('approved advert offers the invoice; running advert shows counts and can be paused', (tester) async {
    final backend = AdsBackend()
      ..created = {'title': 'Gates'}
      ..status = 'awaiting_payment'
      ..hasImage = true;
    await start(tester, backend);
    await bringIntoAccountView(tester, const Key('advertise-link'));
    await tester.tap(find.byKey(const Key('advertise-link')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ad-campaign-c1')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('ad-pay')), findsOneWidget);
    expect(find.byKey(const Key('ad-submit')), findsNothing);
    expect(find.byKey(const Key('ad-stats')), findsNothing);

    backend.status = 'active';
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ad-campaign-c1')));
    await tester.pumpAndSettle();
    expect(find.text('12 views · 3 clicks'), findsOneWidget);
    await tester.ensureVisible(find.byKey(const Key('ad-pause')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ad-pause')));
    await tester.pumpAndSettle();
    expect(find.text('Paused'), findsOneWidget);
    expect(find.byKey(const Key('ad-resume')), findsOneWidget);
  });
}
