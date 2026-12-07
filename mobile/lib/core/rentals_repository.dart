import 'api_client.dart';
import 'idempotency.dart';

/// Equipment rental (docs/api/openapi tag Rentals; IW-091). Browsing is public; the rest acts for the profile in X-Actor-Id.
class RentalsRepository {
  RentalsRepository(this.api);

  final ApiClient api;

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  // public
  Future<List<Map<String, dynamic>>> search({String? category, String? district, String? q}) async {
    final query = Uri(queryParameters: {'category': ?category, 'district': ?district, if (q != null && q.isNotEmpty) 'q': q}).query;
    return _list(await api.get('/rentals${query.isEmpty ? '' : '?$query'}', auth: false));
  }

  Future<Map<String, dynamic>> item(String id) => api.get('/rentals/$id', auth: false);

  Future<Map<String, dynamic>> price(String id, String start, String end, int quantity) =>
      api.get('/rentals/$id/price?${Uri(queryParameters: {'start': start, 'end': end, 'quantity': '$quantity'}).query}', auth: false);

  // customer
  Future<Map<String, dynamic>> book(String actorId, String itemId, Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/rentals/$itemId/bookings', body: data, headers: _h(actorId, key));

  // both sides
  Future<List<Map<String, dynamic>>> bookings(String actorId, {bool asProvider = false}) async =>
      _list(await api.get('/rental-bookings${asProvider ? '?as=provider' : ''}', headers: _h(actorId)));

  Future<Map<String, dynamic>> booking(String actorId, String id) => api.get('/rental-bookings/$id', headers: _h(actorId));

  /// accept, decline, propose, accept-proposal, cancel, handover, acknowledge, extension, extension-approve,
  /// extension-decline, return, charges, complete.
  Future<Map<String, dynamic>> act(String actorId, String id, String action, [Map<String, Object?> body = const {}, IdempotencyKey? key]) =>
      api.post('/rental-bookings/$id/$action', body: body, headers: _h(actorId, key));

  /// accept, dispute (customer), withdraw (provider).
  Future<Map<String, dynamic>> charge(String actorId, String chargeId, String action, [String? note]) =>
      api.post('/rental-charges/$chargeId/$action', body: {'note': ?note}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> messages(String actorId, String id) async => _list(await api.get('/rental-bookings/$id/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> send(String actorId, String id, String body) => api.post('/rental-bookings/$id/messages', body: {'body': body}, headers: _h(actorId));

  // provider
  Future<List<Map<String, dynamic>>> myItems(String actorId) async => _list(await api.get('/me/rental-items', headers: _h(actorId)));

  Future<Map<String, dynamic>> myItem(String actorId, String id) => api.get('/me/rental-items/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> saveItem(String actorId, String? id, Map<String, Object?> data) =>
      id == null ? api.post('/me/rental-items', body: data, headers: _h(actorId)) : api.put('/me/rental-items/$id', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> publish(String actorId, String id, bool on) => api.post('/me/rental-items/$id/publish', body: {'published': on}, headers: _h(actorId));

  Future<Map<String, dynamic>> addUnit(String actorId, String itemId, String code, String? serial) =>
      api.post('/me/rental-items/$itemId/units', body: {'code': code, 'serial': ?serial}, headers: _h(actorId));

  Future<Map<String, dynamic>> updateUnit(String actorId, String unitId, Map<String, Object?> data) => api.patch('/rental-units/$unitId', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> clearUnit(String actorId, String unitId, String note) => api.post('/rental-units/$unitId/clear', body: {'note': note}, headers: _h(actorId));

  Future<Map<String, dynamic>> block(String actorId, String unitId, String kind, String start, String end, String? note) =>
      api.post('/rental-units/$unitId/blocks', body: {'kind': kind, 'start_date': start, 'end_date': end, 'note': ?note}, headers: _h(actorId));

  Future<void> releaseBlock(String actorId, String blockId) => api.delete('/rental-blocks/$blockId', headers: _h(actorId));
}
