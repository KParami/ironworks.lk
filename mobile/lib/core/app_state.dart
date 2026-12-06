import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'auth_repository.dart';
import 'business_repository.dart';
import 'config.dart';
import 'remote_config.dart';
import 'token_store.dart';

/// App-wide state: chosen language and the signed-in user (from GET /me).
class AppState extends ChangeNotifier {
  AppState({required this.prefs, required this.tokens, required this.api}) : auth = AuthRepository(api: api, tokens: tokens),
        business = BusinessRepository(api),
        configRepo = RemoteConfigRepository(api: api, prefs: prefs) {
    config = configRepo.cached();
    api.onSessionExpired = _onSessionExpired;
    final saved = prefs.getString(_localeKey);
    if (saved != null && AppConfig.supportedLocales.contains(saved)) {
      locale = Locale(saved);
      api.localeCode = saved;
    }
  }

  static const _localeKey = 'iw_locale';

  final SharedPreferences prefs;
  final TokenStore tokens;
  final ApiClient api;
  final AuthRepository auth;
  final BusinessRepository business;
  final RemoteConfigRepository configRepo;

  /// Published settings (maintenance, minimum version, announcement, flags). Cached on the phone.
  late RemoteConfig config;

  /// null until the person has chosen a language (UX5-01: choose before sign-up).
  Locale? locale;

  /// Signed-in user, or null when signed out.
  Map<String, dynamic>? me;

  /// True when we hold a session but could not reach the server at start-up.
  bool offlineAtStart = false;

  static Future<AppState> create({TokenStore? tokens, ApiClient? api}) async {
    final prefs = await SharedPreferences.getInstance();
    final store = tokens ?? SecureTokenStore();
    final client = api ?? ApiClient(baseUrl: AppConfig.apiBaseUrl, tokens: store);
    final state = AppState(prefs: prefs, tokens: store, api: client);
    await state.refreshConfig();
    await state.restoreSession();
    return state;
  }

  bool get signedIn => me != null;

  /// Fetches /config (ETag-cached). Called at start-up and whenever the app comes back to the front.
  Future<void> refreshConfig() async {
    config = await configRepo.refresh();
    notifyListeners();
  }

  Future<void> setLocale(String code) async {
    if (!AppConfig.supportedLocales.contains(code)) {
      return;
    }
    await prefs.setString(_localeKey, code);
    locale = Locale(code);
    api.localeCode = code;
    notifyListeners();
    if (signedIn) {
      try {
        me = await api.patch('/me', body: {'preferred_locale': code});
        notifyListeners();
      } on ApiException {
        // Saved on this phone; the server copy is updated next time.
      }
    }
  }

  Future<void> restoreSession() async {
    offlineAtStart = false;
    if (await tokens.refreshToken() == null) {
      me = null;
      return;
    }
    try {
      me = await auth.me();
    } on ApiException catch (e) {
      if (e.isOffline) {
        offlineAtStart = true;
      } else {
        me = null;
      }
    }
    notifyListeners();
  }

  /// Re-reads the account after a change (new business, role, accepted invitation).
  Future<void> refreshMe() async {
    me = await auth.me();
    notifyListeners();
  }

  Future<void> onSignedIn() async {
    me = await auth.me();
    offlineAtStart = false;
    notifyListeners();
  }

  Future<void> signOut() async {
    await auth.logout();
    me = null;
    notifyListeners();
  }

  Future<void> _onSessionExpired() async {
    me = null;
    notifyListeners();
  }
}

/// Makes [AppState] available to every screen: AppScope.of(context).
class AppScope extends InheritedNotifier<AppState> {
  const AppScope({super.key, required AppState state, required super.child}) : super(notifier: state);

  static AppState of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'AppScope missing above this widget');
    return scope!.notifier!;
  }
}
