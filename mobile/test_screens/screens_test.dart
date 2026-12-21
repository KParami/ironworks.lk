// Design pictures of the app (IW-131). NOT part of the normal test run: CI runs
//   flutter test test_screens --update-goldens
// and uploads test_screens/out/*.png as the "ironworks-app-screens" artifact so the owner can see every main
// screen without a phone. Data comes from fixtures recorded from the local demo data (synthetic people only).
// This folder is outside test/, so the analyzer does not treat it as a test; it only ever runs under flutter test.
// ignore_for_file: invalid_use_of_visible_for_testing_member
import 'dart:convert';
import 'dart:io';

import 'package:flutter/painting.dart' as painting;
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:ironworks_app/features/catalog/services_screen.dart';
import 'package:ironworks_app/features/content/help_screen.dart';
import 'package:ironworks_app/features/employment/job_search_screen.dart';
import 'package:ironworks_app/features/labour/labour_request_form_screen.dart';
import 'package:ironworks_app/features/materials/material_product_screen.dart';
import 'package:ironworks_app/features/materials/materials_screen.dart';
import 'package:ironworks_app/features/materials/my_material_products_screen.dart';
import 'package:ironworks_app/features/ads/my_ads_screen.dart';
import 'package:ironworks_app/features/billing/billing_screen.dart';
import 'package:ironworks_app/features/privacy/privacy_centre_screen.dart';
import 'package:ironworks_app/features/property/property_detail_screen.dart';
import 'package:ironworks_app/features/property/property_search_screen.dart';
import 'package:ironworks_app/features/providers/my_provider_profile_screen.dart';
import 'package:ironworks_app/features/providers/provider_screen.dart';
import 'package:ironworks_app/features/providers/providers_screen.dart';
import 'package:ironworks_app/features/rentals/my_rental_items_screen.dart';
import 'package:ironworks_app/features/rentals/rental_item_screen.dart';
import 'package:ironworks_app/features/rentals/rentals_screen.dart';
import 'package:ironworks_app/features/requests/new_request_screen.dart';
import 'package:ironworks_app/features/requests/request_detail_screen.dart';
import 'package:ironworks_app/features/support/support_screen.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _load(String name) =>
    jsonDecode(File('test_screens/fixtures/$name.json').readAsStringSync()) as Map<String, dynamic>;

http.Response _json(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

MockClient _backend(Map<String, dynamic> fx) => MockClient((req) async {
      final path = req.url.path.replaceFirst('/api/v1', '');
      if (req.method != 'GET') {
        return _json(<String, dynamic>{}, 200);
      }
      final hit = (fx['fixtures'] as Map<String, dynamic>)[path] as Map<String, dynamic>?;
      if (hit == null) {
        return _json({'error': {'code': 'not_found', 'message': 'Not found'}}, 404);
      }
      if (hit['file'] != null) {
        // Demo advert pictures (IW-142) come straight from the demo-data folder; no copy kept in the fixtures.
        return http.Response.bytes(File(hit['file'] as String).readAsBytesSync(), hit['status'] as int, headers: {'content-type': 'image/jpeg'});
      }
      return _json(hit['body'] as Object, hit['status'] as int);
    });

String? _firstId(Map<String, dynamic> fx, String path) {
  final body = (fx['fixtures'] as Map<String, dynamic>)[path]?['body'];
  final data = body is Map<String, dynamic> ? body['data'] : null;
  if (data is List && data.isNotEmpty && data.first is Map<String, dynamic>) {
    return (data.first as Map<String, dynamic>)['id'] as String?;
  }
  return null;
}

Future<void> _loadFonts() async {
  // The app's own font (IW-143), from the app's assets.
  final inter = FontLoader('Inter');
  for (final w in ['Regular', 'Medium', 'SemiBold', 'Bold', 'ExtraBold']) {
    inter.addFont(rootBundle.load('assets/fonts/Inter-$w.otf'));
  }
  await inter.load();
  final root = Platform.environment['FLUTTER_ROOT'] ?? '';
  final dir = Directory('$root/bin/cache/artifacts/material_fonts');
  if (!dir.existsSync()) {
    return; // text shows as boxes, the pictures still show the layout
  }
  final roboto = FontLoader('Roboto');
  final icons = FontLoader('MaterialIcons');
  for (final f in dir.listSync().whereType<File>()) {
    final name = f.uri.pathSegments.last;
    final bytes = f.readAsBytes().then((b) => b.buffer.asByteData());
    if (name.startsWith('Roboto-') && name.endsWith('.ttf')) {
      roboto.addFont(bytes);
    } else if (name.startsWith('MaterialIcons-Regular')) {
      icons.addFont(bytes);
    }
  }
  await roboto.load();
  await icons.load();
}

Future<AppState> _state(Map<String, dynamic> fx, {required bool signedIn, String? locale = 'en', bool provider = false}) async {
  SharedPreferences.setMockInitialValues({
    'iw_locale': ?locale,
    if (provider) 'iw_actor': fx['actor'] as String,
    if (provider) 'iw_mode': 'provider',
  });
  final tokens = MemoryTokenStore();
  if (signedIn) {
    await tokens.save(accessToken: 'iwa_demo', refreshToken: 'iwr_demo');
  }
  final api = ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: _backend(fx));
  return AppState.create(tokens: tokens, api: api);
}

void main() {
  setUpAll(_loadFonts);

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 8; i++) {
      await tester.pump(const Duration(milliseconds: 250));
    }
    // Sample photos are decoded outside the fake clock; without this the first picture of a list stays blank (IW-140).
    await tester.runAsync(() async {
      for (final e in find.byType(Image).evaluate().toList()) {
        await precacheImage((e.widget as Image).image, e, onError: (_, _) {}).timeout(const Duration(seconds: 3), onTimeout: () {});
      }
    });
    await tester.pump(const Duration(milliseconds: 100));
  }

  Future<void> shot(WidgetTester tester, String name) async {
    await settle(tester);
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('out/$name.png'));
  }

  Future<void> open(WidgetTester tester, Widget screen, String name) async {
    tester.state<NavigatorState>(find.byType(Navigator).first).push(MaterialPageRoute<void>(builder: (_) => screen));
    await shot(tester, name);
    tester.state<NavigatorState>(find.byType(Navigator).first).pop();
    await settle(tester);
  }

  Future<void> tab(WidgetTester tester, String label, String name) async {
    await tester.tap(find.descendant(of: find.byType(NavigationBar), matching: find.text(label)));
    await shot(tester, name);
  }

  Future<void> run(WidgetTester tester, Future<void> Function() body) async {
    tester.view.physicalSize = const Size(1080, 2340);
    tester.view.devicePixelRatio = 3;
    final previous = FlutterError.onError;
    FlutterError.onError = (d) {}; // pictures from the network cannot load in tests; that is expected here
    painting.debugDisableShadows = false; // real soft shadows, not the black test outlines (IW-140)
    try {
      await body();
    } finally {
      await tester.pumpWidget(const SizedBox());
      await tester.pump(const Duration(seconds: 6));
      FlutterError.onError = previous;
      painting.debugDisableShadows = true;
      tester.view.reset();
    }
  }

  testWidgets('first start and sign-in', (tester) async {
    await run(tester, () async {
      final fx = _load('customer');
      await tester.pumpWidget(IronworksApp(state: await _state(fx, signedIn: false, locale: null)));
      await shot(tester, '01_language');
      await tester.pumpWidget(IronworksApp(state: await _state(fx, signedIn: false)));
      await shot(tester, '02_phone_sign_in');
    });
  });

  testWidgets('customer screens', (tester) async {
    await run(tester, () async {
      final fx = _load('customer');
      final actor = fx['actor'] as String;
      await tester.pumpWidget(IronworksApp(state: await _state(fx, signedIn: true)));
      await shot(tester, '10_home');
      await tab(tester, 'Search', '11_tab_search');
      await tab(tester, 'Activity', '12_tab_activity');
      await tab(tester, 'Messages', '13_tab_messages');
      await tab(tester, 'Home', '10_home_again');
      // My account (IW-147), opened from the top bar.
      await tester.tap(find.byKey(const Key('account-button')));
      await settle(tester);
      await shot(tester, '14_my_account');
      await tester.pageBack();
      await settle(tester);
      final cats = (fx['fixtures']['/categories']['body']['data'] as List).cast<Map<String, dynamic>>();
      final child = (cats.first['children'] as List).cast<Map<String, dynamic>>().first;
      await open(tester, ServicesScreen(family: cats.first['code'] as String, title: cats.first['title'] as String), '20_services_family');
      await open(tester, ProvidersScreen(category: child['code'] as String, title: child['title'] as String), '21_providers');
      final pid = _firstId(fx, '/providers');
      if (pid != null) {
        await open(tester, ProviderScreen(providerId: pid), '22_provider');
      }
      await open(tester, NewRequestScreen(actorId: actor, category: child['code'] as String, categoryTitle: child['title'] as String), '23_new_request');
      final rid = _firstId(fx, '/requests/mine');
      if (rid != null) {
        await open(tester, RequestDetailScreen(actorId: actor, requestId: rid), '24_request_detail');
      }
      await open(tester, MaterialsScreen(actorId: actor), '30_materials');
      final mid = _firstId(fx, '/materials');
      if (mid != null) {
        await open(tester, MaterialProductScreen(actorId: actor, productId: mid), '31_material_product');
      }
      await open(tester, RentalsScreen(actorId: actor), '32_rentals');
      final iid = _firstId(fx, '/rentals');
      if (iid != null) {
        await open(tester, RentalItemScreen(actorId: actor, itemId: iid), '33_rental_item');
      }
      await open(tester, PropertySearchScreen(actorId: actor), '34_property');
      final lid = _firstId(fx, '/properties');
      if (lid != null) {
        await open(tester, PropertyDetailScreen(actorId: actor, listingId: lid), '35_property_detail');
      }
      await open(tester, JobSearchScreen(actorId: actor), '36_jobs');
      final vid = _firstId(fx, '/vacancies');
      if (vid != null) {
        await open(tester, VacancyScreen(actorId: actor, vacancyId: vid), '37_vacancy');
      }
      await open(tester, LabourRequestFormScreen(actorId: actor), '38_hire_workers');
      await open(tester, const HelpScreen(audience: 'customer'), '40_help');
      await open(tester, const SupportScreen(), '41_support');
      await open(tester, const PrivacyCentreScreen(), '42_privacy');
    });
  });

  testWidgets('business screens', (tester) async {
    await run(tester, () async {
      final fx = _load('provider');
      final actor = fx['actor'] as String;
      await tester.pumpWidget(IronworksApp(state: await _state(fx, signedIn: true, provider: true)));
      await shot(tester, '50_business_home');
      await open(tester, MyProviderProfileScreen(actorId: actor), '51_provider_profile');
      await open(tester, BillingScreen(actorId: actor), '52_billing');
      await open(tester, MyAdsScreen(actorId: actor), '53_my_ads');
      await open(tester, MyMaterialProductsScreen(actorId: actor), '54_my_products');
      await open(tester, MyRentalItemsScreen(actorId: actor), '55_my_machines');
    });
  });
}
