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
