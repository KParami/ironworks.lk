import 'api_client.dart';
import 'idempotency.dart';

/// Labour supply (docs/api/openapi tag Labour; IW-092). Nothing is public; every call acts for X-Actor-Id.
class LabourRepository {
  LabourRepository(this.api);

  final ApiClient api;

  static const attendanceStates = ['present', 'late', 'half_day', 'left_early', 'absent'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  // customer
  Future<List<Map<String, dynamic>>> myRequests(String actorId) async => _list(await api.get('/labour-requests', headers: _h(actorId)));

  Future<Map<String, dynamic>> createRequest(String actorId, Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/labour-requests', body: data, headers: _h(actorId, key));

  Future<Map<String, dynamic>> request(String actorId, String id) => api.get('/labour-requests/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> cancel(String actorId, String id) => api.post('/labour-requests/$id/cancel', headers: _h(actorId));

  Future<Map<String, dynamic>> accept(String actorId, String offerId, IdempotencyKey key) => api.post('/labour-offers/$offerId/accept', headers: _h(actorId, key));

  Future<Map<String, dynamic>> review(String actorId, String attendanceId, bool confirm, {bool approveOvertime = false, String? note}) =>
      api.post('/labour-attendance/$attendanceId/${confirm ? 'confirm' : 'dispute'}', body: {'approve_overtime': approveOvertime, 'note': ?note}, headers: _h(actorId));

  // both
  Future<Map<String, dynamic>> work(String actorId, String requestId) => api.get('/labour-requests/$requestId/work', headers: _h(actorId));

  Future<List<Map<String, dynamic>>> messages(String actorId, String offerId) async => _list(await api.get('/labour-offers/$offerId/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> send(String actorId, String offerId, String body) => api.post('/labour-offers/$offerId/messages', body: {'body': body}, headers: _h(actorId));

  // provider
  Future<List<Map<String, dynamic>>> workers(String actorId) async => _list(await api.get('/me/labour-workers', headers: _h(actorId)));

  Future<Map<String, dynamic>> saveWorker(String actorId, String? id, Map<String, Object?> data) =>
      id == null ? api.post('/me/labour-workers', body: data, headers: _h(actorId)) : api.put('/me/labour-workers/$id', body: data, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> feed(String actorId, {String? district}) async =>
      _list(await api.get('/labour-feed${district == null ? '' : '?district=$district'}', headers: _h(actorId)));

  Future<Map<String, dynamic>> asProvider(String actorId, String requestId) => api.get('/labour-requests/$requestId/as-provider', headers: _h(actorId));

  Future<Map<String, dynamic>> submitOffer(String actorId, String requestId, Map<String, Object?> data) =>
      api.put('/labour-requests/$requestId/offer', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> withdraw(String actorId, String offerId) => api.post('/labour-offers/$offerId/withdraw', headers: _h(actorId));

  Future<List<Map<String, dynamic>>> myOffers(String actorId) async => _list(await api.get('/me/labour-offers', headers: _h(actorId)));

  Future<Map<String, dynamic>> recordDay(String actorId, String assignmentId, Map<String, Object?> data) =>
      api.post('/labour-assignments/$assignmentId/attendance', body: data, headers: _h(actorId));
}
