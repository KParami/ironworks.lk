import 'api_client.dart';
import 'idempotency.dart';

/// Industrial property (docs/api/openapi tag Property; IW-081). Search is public; the exact address never comes from it.
class PropertyRepository {
  PropertyRepository(this.api);

  final ApiClient api;

  static const occupancies = ['available', 'under_negotiation', 'held', 'leased', 'unavailable'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  // public
  Future<List<Map<String, dynamic>>> search(Map<String, String> filters) async {
    final q = filters.entries.where((e) => e.value.isNotEmpty).map((e) => '${e.key}=${Uri.encodeQueryComponent(e.value)}').join('&');
    return _list(await api.get('/properties${q.isEmpty ? '' : '?$q'}', auth: false));
  }

  Future<Map<String, dynamic>> listing(String id) => api.get('/properties/$id', auth: false);

  /// Up to four listings side by side (IW-097). Hidden or unknown ids are skipped by the server.
  Future<List<Map<String, dynamic>>> compare(List<String> ids) async =>
      _list(await api.get('/properties/compare?${ids.take(4).map((i) => 'ids[]=${Uri.encodeQueryComponent(i)}').join('&')}', auth: false));

  // saved searches (IW-097)
  Future<List<Map<String, dynamic>>> savedSearches(String actorId) async => _list(await api.get('/me/saved-searches', headers: _h(actorId)));

  Future<Map<String, dynamic>> saveSearch(String actorId, String name, Map<String, String> filters, {bool alerts = true}) => api.post('/me/saved-searches',
      body: {'name': name, 'alerts': alerts, 'filters': {for (final e in filters.entries) if (e.value.isNotEmpty) e.key: e.value}}, headers: _h(actorId));

  Future<Map<String, dynamic>> updateSearch(String actorId, String id, {bool? alerts}) =>
      api.patch('/me/saved-searches/$id', body: {'alerts': ?alerts}, headers: _h(actorId));

  Future<void> deleteSearch(String actorId, String id) async {
    await api.delete('/me/saved-searches/$id', headers: _h(actorId));
  }

  // seeker
  Future<List<Map<String, dynamic>>> favorites(String actorId) async => _list(await api.get('/me/property-favorites', headers: _h(actorId)));

  Future<void> favorite(String actorId, String id, bool on) async {
    if (on) {
      await api.put('/properties/$id/favorite', headers: _h(actorId));
    } else {
      await api.delete('/properties/$id/favorite', headers: _h(actorId));
    }
  }

  Future<Map<String, dynamic>> inquire(String actorId, String listingId, Map<String, Object?> data, IdempotencyKey key) =>
      api.post('/properties/$listingId/inquiries', body: data, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> myInquiries(String actorId) async => _list(await api.get('/me/property-inquiries', headers: _h(actorId)));

  // both sides of an inquiry
  Future<Map<String, dynamic>> inquiry(String actorId, String id) => api.get('/property-inquiries/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> inquiryAction(String actorId, String id, String action, {String? text}) =>
      api.post('/property-inquiries/$id/$action', body: {'text': ?text}, headers: _h(actorId));

  Future<Map<String, dynamic>> proposeViewing(String actorId, String inquiryId, DateTime startsAt, int minutes) =>
      api.post('/property-inquiries/$inquiryId/viewings', body: {'starts_at': startsAt.toUtc().toIso8601String(), 'minutes': minutes}, headers: _h(actorId));

  Future<Map<String, dynamic>> viewingAction(String actorId, String viewingId, String action, {String? reason, DateTime? startsAt}) =>
      api.post('/property-viewings/$viewingId/$action', body: {'reason': ?reason, if (startsAt != null) 'starts_at': startsAt.toUtc().toIso8601String()}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> messages(String actorId, String inquiryId) async => _list(await api.get('/property-inquiries/$inquiryId/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> send(String actorId, String inquiryId, String body) =>
      api.post('/property-inquiries/$inquiryId/messages', body: {'body': body}, headers: _h(actorId));

  // owner
  Future<List<Map<String, dynamic>>> myListings(String actorId) async => _list(await api.get('/me/property-listings', headers: _h(actorId)));

  Future<Map<String, dynamic>> myListing(String actorId, String id) => api.get('/me/property-listings/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> saveListing(String actorId, String? id, Map<String, Object?> data) =>
      id == null ? api.post('/me/property-listings', body: data, headers: _h(actorId)) : api.put('/me/property-listings/$id', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> listingAction(String actorId, String id, String action) => api.post('/me/property-listings/$id/$action', headers: _h(actorId));

  Future<Map<String, dynamic>> setOccupancy(String actorId, String id, String occupancy) =>
      api.put('/me/property-listings/$id/occupancy', body: {'occupancy': occupancy}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> received(String actorId, {String? listingId}) async =>
      _list(await api.get('/me/property-inquiries/received${listingId == null ? '' : '?listing=$listingId'}', headers: _h(actorId)));

  // lease (IW-090) — behind the `lease` module
  Future<Map<String, dynamic>> leaseTerms() => api.get('/lease-terms');

  Future<List<Map<String, dynamic>>> leaseOffers(String actorId, String inquiryId) async =>
      _list(await api.get('/property-inquiries/$inquiryId/lease-offers', headers: _h(actorId)));

  Future<Map<String, dynamic>> sendLeaseOffer(String actorId, String inquiryId, Map<String, Object?> data) =>
      api.post('/property-inquiries/$inquiryId/lease-offers', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> closeLeaseOffer(String actorId, String offerId, String action) => api.post('/lease-offers/$offerId/$action', headers: _h(actorId));

  Future<Map<String, dynamic>> acceptLeaseOffer(String actorId, String offerId, int version, int termsVersion, String locale, IdempotencyKey key) =>
      api.post('/lease-offers/$offerId/accept',
          body: {'version': version, 'terms_version': termsVersion, 'acknowledge': true, 'locale': locale}, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> myLeases(String actorId) async => _list(await api.get('/me/leases', headers: _h(actorId)));

  Future<Map<String, dynamic>> lease(String actorId, String id) => api.get('/leases/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> leaseTransition(String actorId, String id, String action, {String? reason}) =>
      api.post('/leases/$id/$action', body: {'reason': ?reason}, headers: _h(actorId));

  Future<Map<String, dynamic>> leaseRecord(String actorId, String id, Map<String, Object?> data) => api.post('/leases/$id/records', body: data, headers: _h(actorId));
}
