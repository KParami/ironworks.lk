import 'api_client.dart';
import 'document_picker.dart';
import 'idempotency.dart';

/// Private upload in two steps (IW-016): intent for a profile → signed PUT of the bytes.
/// Returns the file as the server sees it; a file the server rejected is reported as `file.rejected`.
Future<Map<String, dynamic>> uploadPrivateFile(ApiClient api, String actorId, String purpose, PickedDocument doc) async {
  final intent = await api.post(
    '/files/upload-intents',
    body: {'purpose': purpose, 'mime': doc.mime, 'size_bytes': doc.bytes.length},
    headers: {'X-Actor-Id': actorId, ...IdempotencyKey().header},
  );
  final file = await api.putBytes(intent['upload_url'] as String, doc.bytes, doc.mime);
  if (file['state'] == 'rejected') {
    throw ApiException(status: 422, code: 'file.rejected', message: '');
  }
  return file;
}
