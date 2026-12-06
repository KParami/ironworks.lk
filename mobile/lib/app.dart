import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'core/app_state.dart';
import 'features/auth/phone_screen.dart';
import 'features/home/home_shell.dart';
import 'features/onboarding/language_screen.dart';
import 'features/onboarding/offline_screen.dart';
import 'l10n/app_localizations.dart';
import 'ui/theme.dart';

class IronworksApp extends StatelessWidget {
  const IronworksApp({super.key, required this.state});

  final AppState state;

  @override
  Widget build(BuildContext context) {
    return AppScope(
      state: state,
      child: ListenableBuilder(
        listenable: state,
        builder: (context, _) => MaterialApp(
          title: 'IRONWORKS.LK',
          debugShowCheckedModeBanner: false,
          theme: AppTheme.light(),
          locale: state.locale ?? const Locale('en'),
          supportedLocales: AppLocalizations.supportedLocales,
          localizationsDelegates: const [
            AppLocalizations.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          home: _homeFor(state),
        ),
      ),
    );
  }

  Widget _homeFor(AppState state) {
    if (state.locale == null) {
      return const LanguageScreen();
    }
    if (state.offlineAtStart) {
      return const OfflineScreen();
    }
    if (!state.signedIn) {
      return const PhoneScreen();
    }
    return const HomeShell();
  }
}
