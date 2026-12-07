import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';

String requestStatusName(AppLocalizations t, String? s) => switch (s) {
      'open' => t.reqStatusOpen,
      'awarded' => t.reqStatusAwarded,
      'expired' => t.reqStatusExpired,
      'cancelled' => t.reqStatusCancelled,
      'closed' => t.reqStatusClosed,
      _ => s ?? '',
    };

String quoteStatusName(AppLocalizations t, String? s) => switch (s) {
      'active' => t.quoteStatusActive,
      'accepted' => t.quoteStatusAccepted,
      'declined' => t.quoteStatusDeclined,
      'withdrawn' => t.quoteStatusWithdrawn,
      _ => s ?? '',
    };

String timingName(AppLocalizations t, String? s) => switch (s) {
      'urgent' => t.timingUrgent,
      'this_week' => t.timingThisWeek,
      'this_month' => t.timingThisMonth,
      _ => t.timingFlexible,
    };

String quoteBasisName(AppLocalizations t, String basis) => switch (basis) {
      'fixed' => t.basisFixed,
      'hourly' => t.basisHourly,
      'daily' => t.basisDaily,
      'per_unit' => t.basisPerUnit,
      _ => t.basisEstimate,
    };

/// "LKR 190,000.50 · per hour" — the basis is always shown, so an hourly rate is never mistaken for a total.
String quotePrice(AppLocalizations t, Map<String, dynamic> q) {
  final basis = q['price_basis'] as String? ?? 'fixed';
  final unit = basis == 'per_unit' ? ' (${q['unit']})' : '';
  return 'LKR ${formatLkr(q['amount'] as String?)} · ${quoteBasisName(t, basis)}$unit';
}

String budgetText(AppLocalizations t, Map<String, dynamic> r) {
  final min = r['budget_min'] as String?;
  final max = r['budget_max'] as String?;
  if (min == null && max == null) {
    return t.budgetNotGiven;
  }
  return t.budgetRange(min == null ? '—' : formatLkr(min), max == null ? '—' : formatLkr(max));
}
