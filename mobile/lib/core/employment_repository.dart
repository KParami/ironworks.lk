import 'api_client.dart';
import 'idempotency.dart';

/// Employment vacancies (docs/api/openapi tag Employment; IW-094). The board is public; the worker profile is
/// private and only the fields the worker ticks are shared with an employer.
class EmploymentRepository {
  EmploymentRepository(this.api);

  final ApiClient api;

  static const shareable = ['skills', 'experience_years', 'qualifications', 'languages', 'about', 'available_from'];
  static const employmentTypes = ['full_time', 'part_time', 'contract', 'temporary'];
  static const shifts = ['day', 'night', 'rotating', 'flexible'];
  static const workTypes = ['on_site', 'field', 'mixed'];
  static const payBases = ['month', 'day', 'hour', 'negotiable'];

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  List<Map<String, dynamic>> _list(Map<String, dynamic> res) => (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  // public
  Future<List<Map<String, dynamic>>> search(Map<String, String> filters) async {
    final q = filters.entries.where((e) => e.value.isNotEmpty).map((e) => '${e.key}=${Uri.encodeQueryComponent(e.value)}').join('&');
    return _list(await api.get('/vacancies${q.isEmpty ? '' : '?$q'}', auth: false));
  }

  Future<Map<String, dynamic>> vacancy(String id) => api.get('/vacancies/$id', auth: false);

  // worker
  Future<Map<String, dynamic>?> profile(String actorId) async => (await api.get('/me/worker-profile', headers: _h(actorId)))['profile'] as Map<String, dynamic>?;

  Future<Map<String, dynamic>?> saveProfile(String actorId, Map<String, Object?> data) async =>
      (await api.put('/me/worker-profile', body: data, headers: _h(actorId)))['profile'] as Map<String, dynamic>?;

  Future<Map<String, dynamic>> apply(String actorId, String vacancyId, List<String> share, String? note, IdempotencyKey key) =>
      api.post('/vacancies/$vacancyId/apply', body: {'share': share, 'note': ?note}, headers: _h(actorId, key));

  Future<List<Map<String, dynamic>>> myApplications(String actorId) async => _list(await api.get('/me/job-applications', headers: _h(actorId)));

  // employer
  Future<List<Map<String, dynamic>>> myVacancies(String actorId) async => _list(await api.get('/me/vacancies', headers: _h(actorId)));

  Future<Map<String, dynamic>> saveVacancy(String actorId, String? id, Map<String, Object?> data) =>
      id == null ? api.post('/me/vacancies', body: data, headers: _h(actorId)) : api.put('/me/vacancies/$id', body: data, headers: _h(actorId));

  Future<Map<String, dynamic>> vacancyAction(String actorId, String id, String action, {bool noFee = false}) =>
      api.post('/me/vacancies/$id/$action', body: {if (action == 'publish') 'no_application_fee': noFee}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> applicationsFor(String actorId, String vacancyId) async =>
      _list(await api.get('/me/vacancies/$vacancyId/applications', headers: _h(actorId)));

  // both sides of an application
  Future<Map<String, dynamic>> application(String actorId, String id) => api.get('/job-applications/$id', headers: _h(actorId));

  Future<Map<String, dynamic>> move(String actorId, String id, String action, {String? note}) =>
      api.post('/job-applications/$id/$action', body: {'note': ?note}, headers: _h(actorId));

  Future<List<Map<String, dynamic>>> messages(String actorId, String id) async => _list(await api.get('/job-applications/$id/messages', headers: _h(actorId)));

  Future<Map<String, dynamic>> send(String actorId, String id, String body) => api.post('/job-applications/$id/messages', body: {'body': body}, headers: _h(actorId));
}
