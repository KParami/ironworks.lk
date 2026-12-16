import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'push.dart';
import 'auth_repository.dart';
import 'ads_repository.dart';
import 'billing_repository.dart';
import 'catalog_repository.dart';
import 'employment_repository.dart';
import 'safety_repository.dart';
import 'business_repository.dart';
import 'privacy_repository.dart';
import 'content_repository.dart';
import 'labour_offline_queue.dart';
import 'labour_repository.dart';
import 'materials_repository.dart';
import 'property_repository.dart';
import 'notifications_repository.dart';
import 'rentals_repository.dart';
import 'providers_repository.dart';
import 'requests_repository.dart';
import 'config.dart';
import 'dev_server.dart';
import 'document_picker.dart';
import 'remote_config.dart';
import 'link_opener.dart';
import 'support_repository.dart';
import 'token_store.dart';
import 'verification_repository.dart';

/// App-wide state: chosen language and the signed-in user (from GET /me).
class AppState extends ChangeNotifier {
  AppState({required this.prefs, required this.tokens, required this.api, DocumentPicker? picker, LinkOpener? links, PushRegistrar? push})
      : push = push ?? const NoPush(),
        auth = AuthRepository(api: api, tokens: tokens),
        picker = picker ?? NativeDocumentPicker(),
        links = links ?? NativeLinkOpener(),
        ads = AdsRepository(api),
        catalog = CatalogRepository(api),
        providers = ProvidersRepository(api),
        requests = RequestsRepository(api),
        notifications = NotificationsRepository(api),
        content = ContentRepository(api),
        rentals = RentalsRepository(api),
        materials = MaterialsRepository(api),
        labour = LabourRepository(api),
        property = PropertyRepository(api),
        employment = EmploymentRepository(api),
        safety = SafetyRepository(api),
        verification = VerificationRepository(api),
        support = SupportRepository(api),
        billing = BillingRepository(api),
        business = BusinessRepository(api),
        privacy = PrivacyRepository(api),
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
  static const _actorKey = 'iw_actor';
  static const _modeKey = 'iw_mode';

  final SharedPreferences prefs;
  final TokenStore tokens;
  final ApiClient api;
  final AuthRepository auth;
  final BusinessRepository business;
  final PrivacyRepository privacy;
  final VerificationRepository verification;
  final SupportRepository support;
  final BillingRepository billing;
  final AdsRepository ads;
  final CatalogRepository catalog;
  final ProvidersRepository providers;
  final RequestsRepository requests;
  final NotificationsRepository notifications;
  final ContentRepository content;
  final RentalsRepository rentals;
  final MaterialsRepository materials;
  final LabourRepository labour;
  final PropertyRepository property;
  final EmploymentRepository employment;
  final SafetyRepository safety;
  final DocumentPicker picker;
  final LinkOpener links;
  final RemoteConfigRepository configRepo;

  /// Published settings (maintenance, minimum version, announcement, flags). Cached on the phone.
  late RemoteConfig config;

  /// null until the person has chosen a language (UX5-01: choose before sign-up).
  Locale? locale;

  /// Signed-in user, or null when signed out.
  Map<String, dynamic>? me;

  /// Selected profile and app mode (ADR-017). Display only — the server checks roles on every call.
  String? selectedActorId;
  String mode = 'customer';

  /// True when we hold a session but could not reach the server at start-up.
  bool offlineAtStart = false;

  /// Push notifications for this phone (IW-123); off unless the build has Firebase settings.
  final PushRegistrar push;
  StreamSubscription<String>? _pushRefresh;

  static Future<AppState> create({TokenStore? tokens, ApiClient? api, DocumentPicker? picker, LinkOpener? links, PushRegistrar? push}) async {
    final prefs = await SharedPreferences.getInstance();
    final store = tokens ?? SecureTokenStore();
    final client = api ?? ApiClient(baseUrl: DevServer.baseUrl(prefs), tokens: store);
    final state = AppState(prefs: prefs, tokens: store, api: client, picker: picker, links: links, push: push ?? await FirebasePush.create());
    await state.refreshConfig();
    await state.restoreSession();
    return state;
  }

  bool get signedIn => me != null;

  List<Map<String, dynamic>> get actors => (me?['actors'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  Map<String, dynamic>? get currentActor {
    for (final a in actors) {
      if (a['id'] == selectedActorId) {
        return a;
      }
    }
    return null;
  }

  bool get providerMode => mode == 'provider';

  static List<String> modesOf(Map<String, dynamic> actor) =>
      (actor['available_modes'] as List<dynamic>? ?? const ['customer']).whereType<String>().toList();

  /// Switch profile and/or mode without signing in again (ADR-017).
  Future<void> switchTo(String actorId, String newMode) async {
    final actor = actors.where((a) => a['id'] == actorId).firstOrNull;
    if (actor == null || !modesOf(actor).contains(newMode)) {
      return;
    }
    selectedActorId = actorId;
    mode = newMode;
    await prefs.setString(_actorKey, actorId);
    await prefs.setString(_modeKey, newMode);
    notifyListeners();
  }

  /// Keeps the saved choice only while it is still allowed by the account's current roles.
  void _reconcileMode() {
    if (me == null) {
      return;
    }
    selectedActorId ??= prefs.getString(_actorKey);
    final savedMode = prefs.getString(_modeKey) ?? mode;
    var actor = currentActor;
    if (actor == null) {
      actor = actors.where((a) => a['type'] == 'individual').firstOrNull ?? actors.firstOrNull;
      selectedActorId = actor?['id'] as String?;
    }
    final allowed = actor == null ? const <String>[] : modesOf(actor);
    mode = allowed.contains(savedMode) ? savedMode : 'customer';
  }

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
      _reconcileMode();
      unawaited(_syncPush());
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
    _reconcileMode();
    notifyListeners();
  }

  Future<void> onSignedIn() async {
    me = await auth.me();
    _reconcileMode();
    offlineAtStart = false;
    notifyListeners();
    unawaited(_syncPush());
  }

  /// Tells the server this phone's push token (and again when Firebase changes it). Best effort: push never
  /// blocks sign-in, and the server keeps the token encrypted and never sends it back (IW-104).
  Future<void> _syncPush() async {
    final token = await push.token();
    if (token == null || token.length < 20) {
      return;
    }
    await _sendPushToken(token);
    _pushRefresh ??= push.onRefresh.listen((t) {
      if (signedIn) {
        unawaited(_sendPushToken(t));
      }
    });
  }

  Future<void> _sendPushToken(String? token) async {
    try {
      await api.put('/me/push-token', body: {'token': token});
    } on ApiException {
      // ignored: tried again at the next start
    }
  }

  Future<void> signOut() async {
    if (push is! NoPush) {
      await _sendPushToken(null); // stop pushes to this phone before the session ends
    }
    await _pushRefresh?.cancel();
    _pushRefresh = null;
    await auth.logout();
    me = null;
    selectedActorId = null;
    mode = 'customer';
    await prefs.remove(_actorKey);
    await prefs.remove(_modeKey);
    await LabourOfflineQueue.clearAll(prefs);
    notifyListeners();
  }

  /// Schedules account deletion (FR-ID-07, Google Play deletion rule). The server signs out every
  /// device, so the app only clears its own copy afterwards.
  Future<void> requestAccountDeletion(String idempotencyKey) async {
    await api.post('/me/deletion', headers: {'Idempotency-Key': idempotencyKey});
    await tokens.clear();
    me = null;
    selectedActorId = null;
    mode = 'customer';
    await prefs.remove(_actorKey);
    await prefs.remove(_modeKey);
    await LabourOfflineQueue.clearAll(prefs);
    notifyListeners();
  }

  /// Cancels a scheduled deletion within the recovery window.
  Future<void> cancelAccountDeletion() async {
    me = await api.delete('/me/deletion');
    _reconcileMode();
    notifyListeners();
  }

  bool get deletionPending => me?['status'] == 'deletion_pending';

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
