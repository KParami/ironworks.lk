import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';

/// Push notification settings (IW-123), fixed at build time with --dart-define. With any value missing, push is
/// simply off: the app never starts Firebase and never asks for the notification permission.
class PushConfig {
  const PushConfig._();

  static const String apiKey = String.fromEnvironment('FIREBASE_API_KEY');
  static const String appId = String.fromEnvironment('FIREBASE_APP_ID');
  static const String senderId = String.fromEnvironment('FIREBASE_SENDER_ID');
  static const String projectId = String.fromEnvironment('FIREBASE_PROJECT_ID');

  static bool get enabled => apiKey.isNotEmpty && appId.isNotEmpty && senderId.isNotEmpty && projectId.isNotEmpty;
}

/// Gives this phone's push token to the app, or null when push is off or the person said no.
abstract class PushRegistrar {
  Future<String?> token();

  Stream<String> get onRefresh;
}

/// Push switched off (no Firebase settings in this build, tests, or Firebase failed to start).
class NoPush implements PushRegistrar {
  const NoPush();

  @override
  Future<String?> token() async => null;

  @override
  Stream<String> get onRefresh => const Stream<String>.empty();
}

/// Firebase Cloud Messaging, started from the build-time settings (no google-services.json in the app or in Git).
class FirebasePush implements PushRegistrar {
  FirebasePush._();

  static Future<PushRegistrar> create() async {
    if (!PushConfig.enabled) {
      return const NoPush();
    }
    try {
      await Firebase.initializeApp(
        options: const FirebaseOptions(
          apiKey: PushConfig.apiKey,
          appId: PushConfig.appId,
          messagingSenderId: PushConfig.senderId,
          projectId: PushConfig.projectId,
        ),
      );
      return FirebasePush._();
    } catch (_) {
      return const NoPush(); // never block the app because push could not start
    }
  }

  @override
  Future<String?> token() async {
    try {
      final messaging = FirebaseMessaging.instance;
      final settings = await messaging.requestPermission();
      if (settings.authorizationStatus == AuthorizationStatus.denied) {
        return null;
      }
      // getToken/onTokenRefresh still work in firebase_messaging 17 but are marked deprecated in favour of the new
      // FID registration (register/onRegistered). Our server sends with the classic FCM token through HTTP v1, so we
      // keep the classic token until that switch is tested on a real phone (IW-123).
      // ignore: deprecated_member_use
      return await messaging.getToken();
    } catch (_) {
      return null;
    }
  }

  @override
  // ignore: deprecated_member_use
  Stream<String> get onRefresh => FirebaseMessaging.instance.onTokenRefresh;
}
