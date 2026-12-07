import 'api_client.dart';

/// Legal documents, acceptance and help articles (docs/api/openapi: /legal, /legal/{kind}, /help, /me/policies/*).
/// Texts are plain text; screens show them with Text widgets (never as HTML or links).
class ContentRepository {
  ContentRepository(this.api);

  final ApiClient api;

  Future<List<Map<String, dynamic>>> legalList() async =>
      ((await api.get('/legal', auth: false))['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  Future<Map<String, dynamic>> legal(String kind) => api.get('/legal/$kind', auth: false);

  Future<List<Map<String, dynamic>>> help({String? audience}) async =>
      ((await api.get(audience == null ? '/help' : '/help?audience=$audience', auth: false))['data'] as List<dynamic>? ?? const [])
          .cast<Map<String, dynamic>>();

  Future<List<Map<String, dynamic>>> pending() async =>
      ((await api.get('/me/policies/pending'))['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  Future<void> accept(String kind, int version, String locale) =>
      api.post('/me/policies/accept', body: {'kind': kind, 'version': version, 'locale': locale});
}
