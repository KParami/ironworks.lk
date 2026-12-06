import 'api_client.dart';
import 'idempotency.dart';

/// Business accounts, members, invitations and roles (docs/api/openapi: IW-013 endpoints).
class BusinessRepository {
  BusinessRepository(this.api);

  final ApiClient api;

  Future<Map<String, dynamic>> createBusiness(Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/organizations', body: data, headers: key.header);

  Future<List<Map<String, dynamic>>> members(String organizationId) async =>
      _list(await api.get('/organizations/$organizationId/members'));

  Future<void> invite(String organizationId, String phone, String orgRole, IdempotencyKey key) =>
      api.post('/organizations/$organizationId/members', body: {'phone': phone, 'org_role': orgRole}, headers: key.header);

  Future<void> removeMembership(String membershipId) => api.delete('/memberships/$membershipId');

  Future<List<Map<String, dynamic>>> invitations() async => _list(await api.get('/me/invitations'));

  Future<void> acceptInvitation(String membershipId) => api.post('/memberships/$membershipId/accept');

  Future<Map<String, dynamic>> activateRole(String actorId, String role, IdempotencyKey key) =>
      api.post('/actors/$actorId/roles', body: {'role': role}, headers: key.header);

  static List<Map<String, dynamic>> _list(Map<String, dynamic> res) =>
      (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
}
