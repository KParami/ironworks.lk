import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// Attendance days recorded while the phone had no connection (IW-100m, FR-LAB-05). Kept only on this phone, per
/// profile, until sent; each entry carries the time it was recorded on the device (`device_recorded_at`), which the
/// server keeps as-is and shows as *entered offline*. No location is ever queued. Cleared on sign-out.
class LabourOfflineQueue {
  static const _prefix = 'iw_lab_queue_';

  /// The server accepts offline entries for 7 days; older ones are shown as too old to send.
  static const maxAge = Duration(days: 7);

  String _key(String actorId) => '$_prefix$actorId';

  Future<List<Map<String, dynamic>>> items(String actorId) async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_key(actorId));
    if (raw == null) {
      return [];
    }
    try {
      return (jsonDecode(raw) as List<dynamic>).cast<Map<String, dynamic>>();
    } catch (_) {
      // A damaged entry is dropped rather than sent.
      await prefs.remove(_key(actorId));
      return [];
    }
  }

  Future<void> _save(String actorId, List<Map<String, dynamic>> list) async {
    final prefs = await SharedPreferences.getInstance();
    if (list.isEmpty) {
      await prefs.remove(_key(actorId));
    } else {
      await prefs.setString(_key(actorId), jsonEncode(list));
    }
  }

  /// Adds or replaces the entry for that worker and day, stamping the device time now.
  Future<void> add(String actorId, String assignmentId, Map<String, Object?> data, {DateTime? now}) async {
    final list = await items(actorId);
    final id = '$assignmentId|${data['work_date']}';
    list.removeWhere((e) => e['id'] == id);
    list.add({
      'id': id,
      'assignment_id': assignmentId,
      'data': {...data, 'device_recorded_at': (now ?? DateTime.now()).toUtc().toIso8601String()},
    });
    await _save(actorId, list);
  }

  Future<void> remove(String actorId, String id) async => _save(actorId, (await items(actorId))..removeWhere((e) => e['id'] == id));

  Future<void> markFailed(String actorId, String id, String message) async {
    final list = await items(actorId);
    for (final e in list) {
      if (e['id'] == id) {
        e['error'] = message;
      }
    }
    await _save(actorId, list);
  }

  /// Removes every profile's queue (sign-out, account deletion).
  static Future<void> clearAll(SharedPreferences prefs) async {
    for (final k in prefs.getKeys().where((k) => k.startsWith(_prefix)).toList()) {
      await prefs.remove(k);
    }
  }
}
