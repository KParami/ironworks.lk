import 'api_client.dart';

/// Provider directory and own provider profile (docs/api/openapi: /providers, /me/provider-profile; IW-030/031).
class ProvidersRepository {
  ProvidersRepository(this.api);

  final ApiClient api;

  static const priceBases = ['fixed', 'starting', 'hourly', 'daily', 'per_unit', 'quote_only'];

  // ------------------------------------------------------------ public (no sign-in token)

  Future<Map<String, dynamic>> search({String? category, String? district, String? q, required String locale, int page = 1}) =>
      api.get('/providers?${Uri(queryParameters: {'category': ?category, 'district': ?district, 'q': ?q, 'locale': locale, 'page': '$page'}).query}', auth: false);

  Future<Map<String, dynamic>> provider(String id, String locale) => api.get('/providers/$id?locale=$locale', auth: false);

  /// Provinces with districts and names in en/si/ta (GET /geo/districts).
  Future<List<Map<String, dynamic>>> districts() async {
    final res = await api.get('/geo/districts', auth: false);
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }

  // ------------------------------------------------------------ own profile

  Map<String, String> _h(String actorId) => {'X-Actor-Id': actorId};

  Future<Map<String, dynamic>> mine(String actorId) => api.get('/me/provider-profile', headers: _h(actorId));

  Future<Map<String, dynamic>> saveProfile(String actorId, Map<String, Object?> data) => api.put('/me/provider-profile', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> saveServices(String actorId, List<Map<String, Object?>> services) =>
      api.put('/me/provider-profile/services', body: {'services': services}, headers: _h(actorId));

  Future<Map<String, dynamic>> saveAreas(String actorId, List<String> districts) =>
      api.put('/me/provider-profile/areas', body: {'districts': districts}, headers: _h(actorId));
}
