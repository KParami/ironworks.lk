import 'api_client.dart';

/// In-app notification centre and reviews (docs/api/openapi: /notifications, /requests/{id}/complete|review, /reviews, /me/reviews).
class NotificationsRepository {
  NotificationsRepository(this.api);

  final ApiClient api;

  Map<String, String> _h(String actorId) => {'X-Actor-Id': actorId};

  Future<Map<String, dynamic>> list(String actorId) => api.get('/notifications', headers: _h(actorId));

  Future<void> readAll(String actorId) => api.post('/notifications/read-all', headers: _h(actorId));

  Future<void> read(String actorId, String id) => api.post('/notifications/$id/read', headers: _h(actorId));

  Future<Map<String, dynamic>> complete(String actorId, String requestId) => api.post('/requests/$requestId/complete', headers: _h(actorId));

  Future<Map<String, dynamic>> review(String actorId, String requestId, int rating, String? body) =>
      api.post('/requests/$requestId/review', body: {'rating': rating, 'body': body}, headers: _h(actorId));

  Future<Map<String, dynamic>> received(String actorId) => api.get('/me/reviews', headers: _h(actorId));

  Future<Map<String, dynamic>> reply(String actorId, String reviewId, String reply) => api.post('/reviews/$reviewId/reply', body: {'reply': reply}, headers: _h(actorId));
}
