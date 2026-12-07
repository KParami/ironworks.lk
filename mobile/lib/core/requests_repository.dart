import 'api_client.dart';
import 'idempotency.dart';

/// Service requests, quotes and the private conversation per quote (docs/api/openapi: /requests, /quotes; IW-032/037/040).
class RequestsRepository {
  RequestsRepository(this.api);

  final ApiClient api;

  static const quoteBases = ['fixed', 'hourly', 'daily', 'per_unit', 'estimate'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  // customer
  Future<Map<String, dynamic>> create(String actorId, Map<String, Object?> data, IdempotencyKey key) => api.post('/requests', body: data, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> mine(String actorId) async => _list(await api.get('/requests/mine', headers: _h(actorId)));

  Future<Map<String, dynamic>> show(String actorId, String id) => api.get('/requests/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> cancel(String actorId, String id) => api.post('/requests/$id/cancel', headers: _h(actorId));

  Future<Map<String, dynamic>> accept(String actorId, String quoteId, IdempotencyKey key) => api.post('/quotes/$quoteId/accept', headers: _h(actorId, key));

  // provider
  Future<List<Map<String, dynamic>>> feed(String actorId) async => _list(await api.get('/requests/feed', headers: _h(actorId)));

  Future<Map<String, dynamic>> asProvider(String actorId, String id) => api.get('/requests/$id/as-provider', headers: _h(actorId));

  Future<Map<String, dynamic>> submitQuote(String actorId, String requestId, Map<String, Object?> data) =>
      api.put('/requests/$requestId/quote', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> withdraw(String actorId, String quoteId) => api.post('/quotes/$quoteId/withdraw', headers: _h(actorId));

  Future<List<Map<String, dynamic>>> myQuotes(String actorId) async => _list(await api.get('/quotes/mine', headers: _h(actorId)));

  // conversation
  Future<List<Map<String, dynamic>>> messages(String actorId, String quoteId) async => _list(await api.get('/quotes/$quoteId/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> send(String actorId, String quoteId, String body) => api.post('/quotes/$quoteId/messages', body: {'body': body}, headers: _h(actorId));
}
