import '../../l10n/app_localizations.dart';

String supportTypeName(AppLocalizations t, String type) => switch (type) {
      'account' => t.supportTypeAccount,
      'verification' => t.supportTypeVerification,
      'payments' => t.supportTypePayments,
      'marketplace' => t.supportTypeMarketplace,
      'technical_problem' => t.supportTypeTechnical,
      'complaint' => t.supportTypeComplaint,
      'suggestion' => t.supportTypeSuggestion,
      _ => t.supportTypeOther,
    };

String supportStatusName(AppLocalizations t, String status) => switch (status) {
      'pending_user' => t.supportStatusPending,
      'resolved' => t.supportStatusResolved,
      'closed' => t.supportStatusClosed,
      _ => t.supportStatusOpen,
    };

String shortDateTime(String? iso) {
  final d = DateTime.tryParse(iso ?? '')?.toLocal();
  if (d == null) {
    return '';
  }
  String two(int n) => n.toString().padLeft(2, '0');
  return '${d.year}-${two(d.month)}-${two(d.day)} ${two(d.hour)}:${two(d.minute)}';
}
