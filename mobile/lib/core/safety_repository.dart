import 'api_client.dart';
import 'idempotency.dart';

/// Report and block (docs/api/openapi tag Safety; IW-095).
class SafetyRepository {
  SafetyRepository(this.api);

  final ApiClient api;

  static const reasons = ['scam', 'fee_request', 'fake', 'unsafe', 'abusive', 'discrimination', 'spam', 'wrong_info', 'other'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  static const conversationKinds = ['quote', 'rental_booking', 'material_order', 'material_quote', 'labour_offer', 'property_inquiry', 'job_application'];

  /// For a conversation, [targetType] is `conversation`, [targetId] the thread id and [conversationKind] its kind; the
  /// server works out the other side. [includeMessages] copies the latest 20 messages for staff (the reporter's choice).
  Future<Map<String, dynamic>> report(String actorId, String targetType, String targetId, String reason, String? details, IdempotencyKey key,
          {String? conversationKind, bool includeMessages = false}) =>
      api.post('/reports',
          body: {
            'target_type': targetType, 'target_id': targetId, 'conversation_kind': ?conversationKind, 'reason': reason, 'details': ?details,
            if (conversationKind != null) 'include_messages': includeMessages,
          },
          headers: _h(actorId, key));

  /// Block the owner of a listing/profile or the other side of a conversation (no account id needed).
  Future<Map<String, dynamic>> blockTarget(String actorId, String targetType, String targetId, {String? conversationKind}) =>
      api.post('/me/blocks', body: {'target_type': targetType, 'target_id': targetId, 'conversation_kind': ?conversationKind}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> myReports(String actorId) async => _list(await api.get('/me/reports', headers: _h(actorId)));

  Future<List<Map<String, dynamic>>> blocks(String actorId) async => _list(await api.get('/me/blocks', headers: _h(actorId)));

  Future<void> block(String actorId, String otherActorId) async {
    await api.put('/me/blocks/$otherActorId', headers: _h(actorId));
  }

  Future<void> unblock(String actorId, String otherActorId) async {
    await api.delete('/me/blocks/$otherActorId', headers: _h(actorId));
  }
}
