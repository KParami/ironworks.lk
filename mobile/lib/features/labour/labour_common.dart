import '../../l10n/app_localizations.dart';

String labourRequestStatus(AppLocalizations t, String? s) => switch (s) {
      'open' => t.reqStatusOpen,
      'awarded' => t.labStatusAwarded,
      'cancelled' => t.reqStatusCancelled,
      'expired' => t.reqStatusExpired,
      _ => s ?? '',
    };

String labourOfferStatus(AppLocalizations t, String? s) => switch (s) {
      'active' => t.quoteStatusActive,
      'accepted' => t.quoteStatusAccepted,
      'declined' => t.quoteStatusDeclined,
      'withdrawn' => t.quoteStatusWithdrawn,
      _ => s ?? '',
    };

String attendanceName(AppLocalizations t, String? s) => switch (s) {
      'present' => t.labPresent,
      'late' => t.labLate,
      'half_day' => t.labHalfDay,
      'left_early' => t.labLeftEarly,
      'absent' => t.labAbsent,
      _ => s ?? '',
    };

String attendanceReview(AppLocalizations t, String? s) => switch (s) {
      'confirmed' => t.labConfirmed,
      'disputed' => t.labDisputed,
      _ => t.labPendingReview,
    };

/// "Welders × 2 · Masons × 1"
String positionsLine(Map<String, dynamic> r) =>
    ((r['positions'] as List?) ?? const []).cast<Map<String, dynamic>>().map((p) => '${p['title'] ?? p['skill']} × ${p['quantity']}').join(' · ');

String datesLine(Map<String, dynamic> r) => '${r['start_date']} → ${r['end_date']}';

String incidentName(AppLocalizations t, String? k) => switch (k) {
      'injury' => t.labIncInjury,
      'near_miss' => t.labIncNearMiss,
      'unsafe_condition' => t.labIncUnsafe,
      'property_damage' => t.labIncDamage,
      _ => t.labIncOther,
    };

String changeStatusName(AppLocalizations t, String? s) => switch (s) {
      'pending' => t.labChPending,
      'approved' => t.labChApproved,
      'declined' => t.labChDeclined,
      _ => t.labChCancelled,
    };

String changeLine(AppLocalizations t, Map<String, dynamic> c, String worker) => switch (c['kind']) {
      'replacement' => t.labChReplacement(worker, c['new_worker'] as String? ?? '', c['from_date'] as String? ?? ''),
      'extension' => t.labChExtension(worker, c['new_end_date'] as String? ?? ''),
      _ => t.labChRemoval(worker, c['from_date'] as String? ?? ''),
    };
