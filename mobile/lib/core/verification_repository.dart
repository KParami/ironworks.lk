import 'api_client.dart';
import 'document_picker.dart';
import 'file_uploader.dart';
import 'idempotency.dart';

/// Verification cases and document upload (docs/api/openapi: /verification-cases, /files; IW-016/017).
/// Every call names the profile with X-Actor-Id; the server checks the person may edit that profile.
class VerificationRepository {
  VerificationRepository(this.api);

  final ApiClient api;

  /// Roles that need staff verification before they work (same rule as Role::requiresVerification).
  static const verifiableRoles = ['SERVICE_PROVIDER', 'TOOL_RENTAL_PROVIDER', 'LABOUR_PROVIDER', 'MATERIAL_SUPPLIER', 'PROPERTY_PROVIDER', 'EMPLOYER'];
  static const kinds = ['nic_front', 'nic_back', 'business_registration', 'authorization_letter', 'qualification', 'other'];
  static const maxBytes = 20 * 1024 * 1024;

  Map<String, String> _actor(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  Future<List<Map<String, dynamic>>> cases(String actorId) async {
    final res = await api.get('/verification-cases', headers: _actor(actorId));
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }

  Future<Map<String, dynamic>> open(String actorId, String role, IdempotencyKey key) =>
      api.post('/verification-cases', body: {'role': role}, headers: _actor(actorId, key));

  /// Upload (intent → signed PUT) then attach to the case. A file the server rejects is reported.
  Future<Map<String, dynamic>> addDocument(String actorId, String caseId, String kind, PickedDocument doc, IdempotencyKey key) async {
    final file = await uploadPrivateFile(api, actorId, 'verification_document', doc);
    return api.post(
      '/verification-cases/$caseId/documents',
      body: {'file_id': file['id'], 'kind': kind},
      headers: _actor(actorId, key),
    );
  }

  Future<Map<String, dynamic>> removeDocument(String actorId, String caseId, String documentId) =>
      api.delete('/verification-cases/$caseId/documents/$documentId', headers: _actor(actorId));

  Future<Map<String, dynamic>> submit(String actorId, String caseId, String? note, IdempotencyKey key) => api.post(
        '/verification-cases/$caseId/submit',
        body: {if (note != null && note.trim().isNotEmpty) 'note': note.trim()},
        headers: _actor(actorId, key),
      );
}
