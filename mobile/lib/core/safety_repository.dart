import 'api_client.dart';
import 'idempotency.dart';

/// Report and block (docs/api/openapi tag Safety; IW-095).
class SafetyRepository {
  SafetyRepository(this.api);

  final ApiClient api;

  static const reasons = ['scam', 'fee_request', 'fake', 'unsafe', 'abusive', 'discrimination', 'spam', 'wrong_info', 'other'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  Future<Map<String, dynamic>> report(String actorId, String targetType, String targetId, String reason, String? details, IdempotencyKey key) =>
      api.post('/reports', body: {'target_type': targetType, 'target_id': targetId, 'reason': reason, 'details': ?details}, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> myReports(String actorId) async => _list(await api.get('/me/reports', headers: _h(actorId)));

  Future<List<Map<String, dynamic>>> blocks(String actorId) async => _list(await api.get('/me/blocks', headers: _h(actorId)));

  Future<void> block(String actorId, String otherActorId) async {
    await api.put('/me/blocks/$otherActorId', headers: _h(actorId));
  }

  Future<void> unblock(String actorId, String otherActorId) async {
    await api.delete('/me/blocks/$otherActorId', headers: _h(actorId));
  }
}
