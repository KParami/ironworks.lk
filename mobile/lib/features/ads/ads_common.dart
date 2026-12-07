import '../../l10n/app_localizations.dart';

String adStatusName(AppLocalizations t, String? status) => switch (status) {
      'draft' => t.adStatusDraft,
      'submitted' => t.adStatusSubmitted,
      'awaiting_payment' => t.adStatusAwaitingPayment,
      'rejected' => t.adStatusRejected,
      'cancelled' => t.adStatusCancelled,
      'scheduled' => t.adStatusScheduled,
      'active' => t.adStatusActive,
      'paused' => t.adStatusPaused,
      'ended' => t.adStatusEnded,
      _ => status ?? '',
    };

String localized(Object? map, String locale) {
  if (map is! Map) {
    return '';
  }
  final v = map[locale] as String?;
  return (v == null || v.isEmpty) ? (map['en'] as String? ?? '') : v;
}

int _cents(String v) {
  final p = v.split('.');
  return int.parse(p[0]) * 100 + int.parse((p.length > 1 ? p[1] : '').padRight(2, '0').substring(0, 2));
}

String _money(int cents) => '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';

/// Same rule as the server (AdService::price): per day × days, then the duration discount on the whole
/// campaign when it is long enough, rounded half up to the cent. Whole cents only.
({String net, String discount}) adPrice(String perDay, int days, {int discountFromDays = 0, int discountPercent = 0}) {
  final gross = _cents(perDay) * days;
  final discount = (discountFromDays > 0 && discountPercent > 0 && days >= discountFromDays) ? (gross * discountPercent + 50) ~/ 100 : 0;
  return (net: _money(gross - discount), discount: _money(discount));
}

String ymd(DateTime d) => '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
