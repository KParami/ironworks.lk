import 'package:flutter/foundation.dart';
import 'package:material_ui/material_ui.dart';

import 'core/app_state.dart';
import 'core/config.dart';
import 'features/auth/phone_screen.dart';
import 'features/home/home_shell.dart';
import 'features/onboarding/language_screen.dart';
import 'features/onboarding/offline_screen.dart';
import 'features/system/maintenance_screen.dart';
import 'features/system/update_required_screen.dart';
import 'l10n/app_localizations.dart';
import 'ui/theme.dart';

class IronworksApp extends StatefulWidget {
  const IronworksApp({super.key, required this.state});

  final AppState state;

  @override
  State<IronworksApp> createState() => _IronworksAppState();
}

class _IronworksAppState extends State<IronworksApp> {
  late final AppLifecycleListener _lifecycle;
  final _navigator = GlobalKey<NavigatorState>();
  bool _wasSignedIn = false;

  /// Signed out (button, account deleted, session ended elsewhere): close every open page, so the sign-in screen
  /// shows at once and no page of the old session stays on top (IW-147).
  void _onState() {
    final now = widget.state.signedIn;
    if (_wasSignedIn && !now) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _navigator.currentState?.popUntil((route) => route.isFirst));
    }
    _wasSignedIn = now;
  }

  @override
  void initState() {
    super.initState();
    // Re-read published settings when the app returns to the front (MOB-C01).
    _lifecycle = AppLifecycleListener(onResume: () => widget.state.refreshConfig());
    _wasSignedIn = widget.state.signedIn;
    widget.state.addListener(_onState);
  }

  @override
  void dispose() {
    widget.state.removeListener(_onState);
    _lifecycle.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final state = widget.state;
    return AppScope(
      state: state,
      child: ListenableBuilder(
        listenable: state,
        builder: (context, _) => MaterialApp(
          navigatorKey: _navigator,
          title: 'IRONWORKS.LK',
          debugShowCheckedModeBanner: false,
          theme: AppTheme.light(state.config.themeLight),
          darkTheme: AppTheme.dark(state.config.themeDark),
          themeMode: ThemeMode.system,
          locale: state.locale ?? const Locale('en'),
          supportedLocales: AppLocalizations.supportedLocales,
          // App strings + Material/Cupertino/widgets strings for en, si, ta (material_ui, Flutter 3.47+).
          localizationsDelegates: const [AppLocalizations.delegate, ...GlobalMaterialLocalizations.delegates],
          home: _homeFor(state),
        ),
      ),
    );
  }

  Widget _homeFor(AppState state) {
    if (state.locale == null) {
      return const LanguageScreen();
    }
    if (state.config.maintenance) {
      return const MaintenanceScreen();
    }
    if (state.config.updateRequired(AppConfig.appVersion, defaultTargetPlatform)) {
      return const UpdateRequiredScreen();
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
