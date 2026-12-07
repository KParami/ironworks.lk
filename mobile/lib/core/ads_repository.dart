import 'dart:typed_data';

import 'api_client.dart';
import 'document_picker.dart';
import 'file_uploader.dart';
import 'idempotency.dart';

/// Adverts (docs/api/openapi: /ads, /ad-placements, /ad-campaigns; IW-071).
class AdsRepository {
  AdsRepository(this.api);

  final ApiClient api;

  static const imageMimes = ['image/jpeg', 'image/png', 'image/webp'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  // ------------------------------------------------------------ public (no personal data)

  Future<List<Map<String, dynamic>>> serve(String placement, {String? district, required String locale}) async {
    final q = Uri(queryParameters: {'placement': placement, 'district': ?district, 'locale': locale}).query;
    final res = await api.get('/ads?$q', auth: false);
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }

  Future<Uint8List> creative(String campaignId) => api.getBytes('/ads/$campaignId/creative');

  /// Impression or click. Failures are ignored: counting must never disturb the person.
  Future<void> record(String campaignId, String type) async {
    try {
      await api.post('/ads/$campaignId/events', body: {'type': type}, auth: false);
    } catch (_) {}
  }

  // ------------------------------------------------------------ advertiser

  /// Places for sale plus the rules staff set in the admin (length, open-advert limit, duration discount, terms).
  Future<({List<Map<String, dynamic>> placements, Map<String, dynamic> rules})> placements(String actorId) async {
    final res = await api.get('/ad-placements', headers: _h(actorId));
    return (
      placements: (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>(),
      rules: (res['rules'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
    );
  }

  Future<List<Map<String, dynamic>>> campaigns(String actorId) async {
    final res = await api.get('/ad-campaigns', headers: _h(actorId));
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }

  Future<Map<String, dynamic>> campaign(String actorId, String id) => api.get('/ad-campaigns/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> create(String actorId, Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/ad-campaigns', body: data, headers: _h(actorId, key));

  Future<Map<String, dynamic>> update(String actorId, String id, Map<String, Object?> data) => api.put('/ad-campaigns/$id', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> setImage(String actorId, String id, PickedDocument doc) async {
    final file = await uploadPrivateFile(api, actorId, 'ad_creative', doc);
    return api.put('/ad-campaigns/$id/creative', body: {'file_id': file['id']}, headers: _h(actorId));
  }

  Future<Map<String, dynamic>> submit(String actorId, String id, IdempotencyKey key) => api.post('/ad-campaigns/$id/submit', headers: _h(actorId, key));

  Future<Map<String, dynamic>> cancel(String actorId, String id) => api.post('/ad-campaigns/$id/cancel', headers: _h(actorId));

  Future<Map<String, dynamic>> setPaused(String actorId, String id, bool paused) =>
      api.put('/ad-campaigns/$id/paused', body: {'paused': paused}, headers: _h(actorId));
}
