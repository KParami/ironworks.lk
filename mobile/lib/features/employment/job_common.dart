import 'package:material_ui/material_ui.dart';

import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';

String jobTypeName(AppLocalizations t, String? s) => switch (s) {
      'full_time' => t.jbFullTime,
      'part_time' => t.jbPartTime,
      'contract' => t.jbContract,
      'temporary' => t.jbTemporary,
      _ => s ?? '',
    };

String shiftName(AppLocalizations t, String? s) => switch (s) {
      'day' => t.jbDay,
      'night' => t.jbNight,
      'rotating' => t.jbRotating,
      'flexible' => t.jbFlexible,
      _ => s ?? '',
    };

String workTypeName(AppLocalizations t, String? s) => switch (s) {
      'on_site' => t.jbOnSite,
      'field' => t.jbField,
      'mixed' => t.jbMixed,
      _ => s ?? '',
    };

String payBasisName(AppLocalizations t, String? s) => switch (s) {
      'month' => t.jbPerMonth,
      'day' => t.jbPerDay,
      'hour' => t.jbPerHour,
      _ => t.jbNegotiable,
    };

/// "LKR 85,000.00 – 110,000.00 / month", or "Negotiable". Pay that was not given is never invented.
String payLine(AppLocalizations t, Map<String, dynamic> v) {
  final p = (v['pay'] as Map?) ?? const {};
  final min = p['min'] as String?;
  final max = p['max'] as String?;
  if (p['basis'] == 'negotiable' || min == null) {
    return t.jbNegotiable;
  }
  return 'LKR ${formatLkr(min)}${max == null ? '' : ' – ${formatLkr(max)}'} / ${payBasisName(t, p['basis'] as String?)}';
}

String applicationStatus(AppLocalizations t, String? s) => switch (s) {
      'submitted' => t.jbStSubmitted,
      'viewed' => t.jbStViewed,
      'shortlisted' => t.jbStShortlisted,
      'interview' => t.jbStInterview,
      'offer' => t.jbStOffer,
      'accepted' => t.jbStAccepted,
      'rejected' => t.jbStRejected,
      'withdrawn' => t.jbStWithdrawn,
      _ => s ?? '',
    };

String vacancyStatus(AppLocalizations t, String? s) => switch (s) {
      'draft' => t.jbVDraft,
      'published' => t.jbVPublished,
      'paused' => t.jbVPaused,
      'closed' => t.jbVClosed,
      'expired' => t.jbVExpired,
      _ => s ?? '',
    };

String shareFieldName(AppLocalizations t, String f) => switch (f) {
      'skills' => t.jbFSkills,
      'experience_years' => t.jbFExperience,
      'qualifications' => t.jbFQualifications,
      'languages' => t.jbFLanguages,
      'about' => t.jbFAbout,
      'available_from' => t.jbFAvailable,
      _ => f,
    };

/// Shared profile value as text (skills come as {code, title}).
String sharedValue(Object? v) {
  if (v is List) {
    return v.map((e) => e is Map ? (e['title'] ?? e['code'] ?? '').toString() : e.toString()).join(', ');
  }
  return v?.toString() ?? '';
}

/// Reminder shown on every vacancy: applying is free.
class NoFeeBanner extends StatelessWidget {
  const NoFeeBanner({super.key});

  @override
  Widget build(BuildContext context) {
    return Card(
      key: const Key('jb-nofee'),
      child: ListTile(leading: const Icon(Icons.money_off_outlined), title: Text(AppLocalizations.of(context).jbNoFee)),
    );
  }
}
