import 'api_client.dart';
import 'idempotency.dart';

/// Privacy centre: marketing consent per purpose and privacy requests (docs/api/openapi: IW-018b).
class PrivacyRepository {
  PrivacyRepository(this.api);

  final ApiClient api;

  static const purposes = ['marketing_sms', 'marketing_push', 'marketing_email'];
  static const requestTypes = ['access', 'export', 'correction', 'objection', 'other'];

  Future<List<Map<String, dynamic>>> consents() async => _list(await api.get('/me/consents'));

  Future<Map<String, dynamic>> setConsent(String purpose, bool granted) =>
      api.put('/me/consents/$purpose', body: {'granted': granted, 'source': 'app'});

  Future<List<Map<String, dynamic>>> requests() async => _list(await api.get('/privacy-requests'));

  Future<Map<String, dynamic>> submit(String type, String? details, IdempotencyKey key) => api.post(
        '/privacy-requests',
        body: {'type': type, if (details != null && details.trim().isNotEmpty) 'details': details.trim()},
        headers: key.header,
      );

  static List<Map<String, dynamic>> _list(Map<String, dynamic> res) =>
      (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
}
