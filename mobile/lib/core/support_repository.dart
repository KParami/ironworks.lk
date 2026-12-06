import 'api_client.dart';
import 'document_picker.dart';
import 'file_uploader.dart';
import 'idempotency.dart';

/// Support tickets (docs/api/openapi: /support/tickets, IW-043). Only the signed-in person's own tickets.
class SupportRepository {
  SupportRepository(this.api);

  final ApiClient api;

  static const types = ['account', 'verification', 'payments', 'marketplace', 'technical_problem', 'complaint', 'suggestion', 'other'];
  static const maxAttachments = 5;

  Future<List<Map<String, dynamic>>> tickets() async {
    final res = await api.get('/support/tickets');
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }

  Future<Map<String, dynamic>> ticket(String id) => api.get('/support/tickets/$id');

  /// Screenshots are uploaded for the given profile first; their IDs go with the message.
  Future<String> uploadAttachment(String actorId, PickedDocument doc) async =>
      (await uploadPrivateFile(api, actorId, 'support_attachment', doc))['id'] as String;

  Future<Map<String, dynamic>> open({
    required String type,
    required String mode,
    required String subject,
    required String body,
    String? relatedReference,
    List<String> fileIds = const [],
    required IdempotencyKey key,
  }) =>
      api.post(
        '/support/tickets',
        body: {
          'type': type,
          'mode': mode,
          'subject': subject.trim(),
          'body': body.trim(),
          if (relatedReference != null && relatedReference.trim().isNotEmpty) 'related_reference': relatedReference.trim(),
          if (fileIds.isNotEmpty) 'attachment_file_ids': fileIds,
        },
        headers: key.header,
      );

  Future<Map<String, dynamic>> reply(String id, String body, List<String> fileIds, IdempotencyKey key) => api.post(
        '/support/tickets/$id/messages',
        body: {'body': body.trim(), if (fileIds.isNotEmpty) 'attachment_file_ids': fileIds},
        headers: key.header,
      );

  Future<Map<String, dynamic>> rate(String id, int score, String? comment) => api.post(
        '/support/tickets/$id/rating',
        body: {'score': score, if (comment != null && comment.trim().isNotEmpty) 'comment': comment.trim()},
      );
}
