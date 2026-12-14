import 'api_client.dart';
import 'idempotency.dart';

/// Building materials (docs/api/openapi tag Materials; IW-093). Browsing is public; the rest acts for X-Actor-Id.
class MaterialsRepository {
  MaterialsRepository(this.api);

  final ApiClient api;

  static const units = ['piece', 'kg', 'ton', 'bag', 'sheet', 'length', 'm', 'm2', 'm3', 'litre', 'box', 'roll', 'set', 'cube'];
  static const attributes = ['size', 'thickness', 'grade', 'colour', 'length', 'weight', 'standard'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  Future<List<Map<String, dynamic>>> search({String? category, String? district, String? q, bool inStock = false}) async {
    final query = Uri(queryParameters: {'category': ?category, 'district': ?district, if (q != null && q.isNotEmpty) 'q': q, if (inStock) 'in_stock': '1'}).query;
    return _list(await api.get('/materials${query.isEmpty ? '' : '?$query'}', auth: false));
  }

  Future<Map<String, dynamic>> product(String id) => api.get('/materials/$id', auth: false);

  /// Up to four listed products side by side, with each supplier's completed orders (IW-102).
  Future<List<Map<String, dynamic>>> compare(List<String> ids) async =>
      _list(await api.get('/materials/compare?${ids.take(4).map((i) => 'ids[]=${Uri.encodeQueryComponent(i)}').join('&')}', auth: false));

  Future<Map<String, dynamic>> order(String actorId, String productId, Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/materials/$productId/orders', body: data, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> orders(String actorId, {bool asSupplier = false}) async =>
      _list(await api.get('/material-orders${asSupplier ? '?as=supplier' : ''}', headers: _h(actorId)));

  Future<Map<String, dynamic>> orderDetail(String actorId, String id) => api.get('/material-orders/$id', headers: _h(actorId));

  /// confirm, decline, cancel, preparing, ready, dispatched, deliveries, received, issues.
  Future<Map<String, dynamic>> act(String actorId, String id, String action, [Map<String, Object?> body = const {}, IdempotencyKey? key]) =>
      api.post('/material-orders/$id/$action', body: body, headers: _h(actorId, key));

  Future<Map<String, dynamic>> answerIssue(String actorId, String issueId, bool agree, String? note) =>
      api.post('/material-issues/$issueId/${agree ? 'agree' : 'reject'}', body: {'note': ?note}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> messages(String actorId, String id) async => _list(await api.get('/material-orders/$id/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> send(String actorId, String id, String body) => api.post('/material-orders/$id/messages', body: {'body': body}, headers: _h(actorId));

  // supplier
  Future<List<Map<String, dynamic>>> myProducts(String actorId) async => _list(await api.get('/me/material-products', headers: _h(actorId)));

  Future<Map<String, dynamic>> myProduct(String actorId, String id) => api.get('/me/material-products/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> saveProduct(String actorId, String? id, Map<String, Object?> data) => id == null
      ? api.post('/me/material-products', body: data, headers: _h(actorId))
      : api.put('/me/material-products/$id', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> publish(String actorId, String id, bool on) => api.post('/me/material-products/$id/publish', body: {'published': on}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> ledger(String actorId, String id) async => _list(await api.get('/me/material-products/$id/stock', headers: _h(actorId)));

  Future<List<Map<String, dynamic>>> adjust(String actorId, String id, String change, String reason, String? note) async =>
      _list(await api.post('/me/material-products/$id/stock', body: {'change': change, 'reason': reason, 'note': ?note}, headers: _h(actorId)));

  // Requests for quotation (IW-098). Totals of a quote are always computed by the server.
  Future<Map<String, dynamic>> createRfq(String actorId, Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/material-rfqs', body: data, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> myRfqs(String actorId) async => _list(await api.get('/me/material-rfqs', headers: _h(actorId)));

  Future<Map<String, dynamic>> myRfq(String actorId, String id) => api.get('/me/material-rfqs/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> rfqAction(String actorId, String id, String action) => api.post('/me/material-rfqs/$id/$action', headers: _h(actorId));

  Future<Map<String, dynamic>> acceptQuote(String actorId, String rfqId, String versionId, IdempotencyKey key) =>
      api.post('/me/material-rfqs/$rfqId/accept', body: {'version_id': versionId}, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> rfqFeed(String actorId, {String? district}) async =>
      _list(await api.get('/material-rfqs${district == null || district.isEmpty ? '' : '?district=$district'}', headers: _h(actorId)));

  Future<Map<String, dynamic>> rfqForSupplier(String actorId, String id) => api.get('/material-rfqs/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> submitQuote(String actorId, String rfqId, Map<String, Object?> data) =>
      api.post('/material-rfqs/$rfqId/quotes', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> withdrawQuote(String actorId, String quoteId) => api.post('/material-quotes/$quoteId/withdraw', headers: _h(actorId));

  Future<List<Map<String, dynamic>>> quoteMessages(String actorId, String quoteId) async =>
      _list(await api.get('/material-quotes/$quoteId/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> sendQuoteMessage(String actorId, String quoteId, String body) =>
      api.post('/material-quotes/$quoteId/messages', body: {'body': body}, headers: _h(actorId));
}
