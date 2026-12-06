import 'api_client.dart';
import 'config.dart';
import 'token_store.dart';

class OtpChallenge {
  OtpChallenge({required this.id, required this.phoneE164, required this.resendAfterSeconds});

  final String id;
  final String phoneE164;
  final int resendAfterSeconds;
}

/// Sign-in calls (docs/api/openapi: /auth/otp/request, /auth/otp/verify, /auth/logout, /me).
class AuthRepository {
  AuthRepository({required this.api, required this.tokens});

  final ApiClient api;
  final TokenStore tokens;

  Future<OtpChallenge> requestCode(String phoneE164) async {
    final res = await api.post('/auth/otp/request', body: {'phone': phoneE164}, auth: false);
    return OtpChallenge(
      id: res['challenge_id'] as String,
      phoneE164: phoneE164,
      resendAfterSeconds: (res['resend_after_seconds'] as num?)?.toInt() ?? 60,
    );
  }

  /// Returns true when a new account was created.
  Future<bool> verify(OtpChallenge challenge, String code, {required String locale}) async {
    final res = await api.post(
      '/auth/otp/verify',
      auth: false,
      body: {
        'challenge_id': challenge.id,
        'code': code,
        'device': {'platform': 'android', 'app_version': AppConfig.appVersion, 'locale': locale},
      },
    );
    await tokens.save(
      accessToken: res['access_token'] as String,
      refreshToken: res['refresh_token'] as String,
    );
    return res['is_new_user'] == true;
  }

  Future<Map<String, dynamic>> me() => api.get('/me');

  Future<void> logout() async {
    try {
      await api.post('/auth/logout');
    } on ApiException {
      // Signing out locally must always work, even offline.
    }
    await tokens.clear();
  }
}
