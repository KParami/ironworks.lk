import 'package:flutter_test/flutter_test.dart';
import 'package:ironworks_app/core/config.dart';
import 'package:ironworks_app/core/dev_server.dart';
import 'package:ironworks_app/features/system/dev_server_screen.dart';
import 'package:ironworks_app/l10n/app_localizations.dart';
import 'package:ironworks_app/ui/brand.dart';
import 'package:ironworks_app/ui/illustrations.dart';
import 'package:ironworks_app/ui/theme.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  group('category pictures (IW-110a)', () {
    test('families and known sub-categories get a matching picture', () {
      expect(categoryArt('C'), 'gates');
      expect(categoryArt('C.12'), 'gates');
      expect(categoryArt('C.22'), 'shutters');
      expect(categoryArt('A.13'), 'stairs');
      expect(categoryArt('B.07'), 'roofing');
      expect(categoryArt('I'), 'hardware');
      expect(categoryArt('J.04'), 'property');
    });

    test('unknown or empty codes fall back safely', () {
      expect(categoryArt(null), 'more');
      expect(categoryArt(''), 'more');
      expect(categoryArt('Z.99'), 'more');
      expect(moduleArt('materials'), 'hardware');
      expect(moduleArt('rentals'), 'rental');
      expect(moduleArt('nope'), 'more');
    });

    test('every mapped picture has an asset name', () {
      for (final code in ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'A.13', 'C.14', 'C.21', 'C.24', 'D.12', 'D.14', 'D.16', 'E.23']) {
        expect(Illustration.names, contains(categoryArt(code)), reason: code);
      }
    });

    testWidgets('a category tile shows its label and reacts to a tap', (tester) async {
      var taps = 0;
      await tester.pumpWidget(MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(body: Center(child: CategoryTile(key: const Key('tile'), art: 'gates', label: 'Gates', onTap: () => taps++))),
      ));
      expect(find.text('Gates'), findsOneWidget);
      expect(find.byType(Illustration), findsOneWidget);
      await tester.tap(find.byKey(const Key('tile')));
      expect(taps, 1);
    });
  });

  group('theme (IW-110a)', () {
    test('buttons use the accessible dark orange, text is navy', () {
      final theme = AppTheme.light();
      expect(theme.colorScheme.secondary, Brand.action);
      expect(theme.colorScheme.primary, Brand.navy);
      expect(theme.filledButtonTheme.style?.backgroundColor?.resolve(<WidgetState>{}), Brand.action);
    });

    test('published colours still override the brand tokens', () {
      final theme = AppTheme.light({'primary': '#112233'});
      expect(theme.colorScheme.primary, const Color(0xFF112233));
    });
  });

  group('test server address (debug builds only)', () {
    test('accepts http(s) addresses ending in /api/v1 only', () {
      expect(DevServer.isValid('http://192.168.1.20:8000/api/v1'), isTrue);
      expect(DevServer.isValid('https://api-staging.example.test/api/v1/'), isTrue);
      expect(DevServer.isValid('http://192.168.1.20:8000'), isFalse);
      expect(DevServer.isValid('ftp://192.168.1.20/api/v1'), isFalse);
      expect(DevServer.isValid('http://user:pw@192.168.1.20/api/v1'), isFalse);
      expect(DevServer.isValid('http://192.168.1.20/api/v1?x=1'), isFalse);
      expect(DevServer.isValid('not a url'), isFalse);
    });

    test('a saved address is used, an invalid one is ignored, reset goes back', () async {
      SharedPreferences.setMockInitialValues({});
      final prefs = await SharedPreferences.getInstance();
      expect(DevServer.baseUrl(prefs), AppConfig.apiBaseUrl);
      await DevServer.save(prefs, 'http://192.168.1.20:8000/api/v1/');
      expect(DevServer.baseUrl(prefs), 'http://192.168.1.20:8000/api/v1');
      await prefs.setString(DevServer.prefsKey, 'javascript:alert(1)');
      expect(DevServer.baseUrl(prefs), AppConfig.apiBaseUrl);
      await DevServer.reset(prefs);
      expect(prefs.getString(DevServer.prefsKey), isNull);
    });
  });

  testWidgets('test server screen checks the address before testing the connection (IW-113)', (tester) async {
    SharedPreferences.setMockInitialValues({});
    await tester.pumpWidget(MaterialApp(
      localizationsDelegates: const [AppLocalizations.delegate, ...GlobalMaterialLocalizations.delegates],
      supportedLocales: AppLocalizations.supportedLocales,
      home: const DevServerScreen(),
    ));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('dev-server-test')), findsOneWidget);
    await tester.enterText(find.byKey(const Key('dev-server-field')), 'not an address');
    await tester.tap(find.byKey(const Key('dev-server-test')));
    await tester.pump();
    expect(find.text('Use http(s)://address:port/api/v1'), findsOneWidget);
    expect(find.byKey(const Key('dev-server-result')), findsNothing);
  });
}
