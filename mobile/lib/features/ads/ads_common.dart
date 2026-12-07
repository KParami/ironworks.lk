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

/// price per day × days, on integer cents (no floating point). "1000.50", 3 → "3001.50".
String multiplyMoney(String perDay, int days) {
  final p = perDay.split('.');
  final cents = (int.parse(p[0]) * 100 + int.parse((p.length > 1 ? p[1] : '').padRight(2, '0').substring(0, 2))) * days;
  return '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';
}

String ymd(DateTime d) => '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
