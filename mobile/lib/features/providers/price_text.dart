import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';

/// One service's price as the provider stated it. Hourly and fixed are never shown as the same thing (CAT-03).
String priceText(AppLocalizations t, Map<String, dynamic> s) {
  final amount = 'LKR ${formatLkr(s['price_amount'] as String?)}';
  return switch (s['price_basis'] as String?) {
    'fixed' => t.priceFixed(amount),
    'starting' => t.priceStarting(amount),
    'hourly' => t.priceHourly(amount),
    'daily' => t.priceDaily(amount),
    'per_unit' => t.pricePerUnit(amount, s['unit'] as String? ?? ''),
    _ => t.priceQuote,
  };
}

String priceBasisName(AppLocalizations t, String basis) => switch (basis) {
      'fixed' => t.basisFixed,
      'starting' => t.basisStarting,
      'hourly' => t.basisHourly,
      'daily' => t.basisDaily,
      'per_unit' => t.basisPerUnit,
      _ => t.priceQuote,
    };
