import 'api_client.dart';

/// Service categories (docs/api/openapi: GET /categories; IW-024). Public, in the reader's language.
class CatalogRepository {
  CatalogRepository(this.api);

  final ApiClient api;

  Future<List<Map<String, dynamic>>> categories(String locale, {String? module}) async {
    final q = Uri(queryParameters: {'locale': locale, 'module': ?module}).query;
    final res = await api.get('/categories?$q', auth: false);
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }
}
