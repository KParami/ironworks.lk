import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';

String listingStatus(AppLocalizations t, String? s) => switch (s) {
      'draft' => t.prDraft,
      'submitted' => t.prSubmitted,
      'changes_requested' => t.prChanges,
      'published' => t.prPublished,
      'paused' => t.prPaused,
      'expired' => t.prExpired,
      'withdrawn' => t.prWithdrawn,
      'rejected' => t.prRejected,
      _ => s ?? '',
    };

String occupancyName(AppLocalizations t, String? s) => switch (s) {
      'available' => t.prOccAvailable,
      'under_negotiation' => t.prOccNegotiating,
      'held' => t.prOccHeld,
      'leased' => t.prOccLeased,
      'unavailable' => t.prOccUnavailable,
      _ => s ?? '',
    };

String inquiryStatus(AppLocalizations t, String? s) => switch (s) {
      'open' => t.prIqOpen,
      'answered' => t.prIqAnswered,
      'details_requested' => t.prIqDetails,
      'declined' => t.prIqDeclined,
      'closed' => t.prIqClosed,
      _ => s ?? '',
    };

String viewingStatus(AppLocalizations t, String? s) => switch (s) {
      'proposed' => t.prVwProposed,
      'confirmed' => t.prVwConfirmed,
      'cancelled' => t.prVwCancelled,
      'declined' => t.prVwDeclined,
      'completed' => t.prVwCompleted,
      'no_show' => t.prVwNoShow,
      'expired' => t.prVwExpired,
      _ => s ?? '',
    };

/// "LKR 450,000.00 / month" or "Negotiable".
String priceLine(AppLocalizations t, Map<String, dynamic> l) {
  final p = (l['price'] as Map?)?.cast<String, dynamic>() ?? const {};
  final period = p['period'] as String?;
  final per = switch (period) { 'day' => t.prPerDay, 'month' => t.prPerMonth, 'year' => t.prPerYear, _ => '' };
  if (p['rent'] == null) {
    return t.prNegotiable;
  }
  return 'LKR ${formatLkr(p['rent'] as String?)}${per.isEmpty ? '' : ' / $per'}${period == 'negotiable' ? ' (${t.prNegotiable})' : ''}';
}

String purposeLine(AppLocalizations t, Map<String, dynamic> l) =>
    [if (l['for_rent'] == true) t.prRent, if (l['for_lease'] == true) t.prLease].join(' · ');

String areaLine(Map<String, dynamic> l) => '${l['floor_area']} ${l['area_unit']}';
