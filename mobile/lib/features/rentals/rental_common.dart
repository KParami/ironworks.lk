import 'package:material_ui/material_ui.dart';

import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';

String rentalStatusName(AppLocalizations t, String? s) => switch (s) {
      'requested' => t.rentStatusRequested,
      'proposed' => t.rentStatusProposed,
      'confirmed' => t.rentStatusConfirmed,
      'active' => t.rentStatusActive,
      'returned' => t.rentStatusReturned,
      'completed' => t.rentStatusCompleted,
      'declined' => t.rentStatusDeclined,
      'cancelled' => t.rentStatusCancelled,
      'expired' => t.rentStatusExpired,
      _ => s ?? '',
    };

String unitStatusName(AppLocalizations t, String? s) => switch (s) {
      'available' => t.unitAvailable,
      'needs_check' => t.unitNeedsCheck,
      'maintenance' => t.unitMaintenance,
      'retired' => t.unitRetired,
      _ => s ?? '',
    };

String chargeKindName(AppLocalizations t, String? s) => switch (s) {
      'late' => t.chargeLate,
      'damage' => t.chargeDamage,
      'fuel' => t.chargeFuel,
      'cleaning' => t.chargeCleaning,
      'delivery' => t.chargeDelivery,
      _ => t.chargeOther,
    };

String chargeStatusName(AppLocalizations t, String? s) => switch (s) {
      'accepted' => t.chargeAccepted,
      'disputed' => t.chargeDisputed,
      'withdrawn' => t.chargeWithdrawn,
      _ => t.chargeProposed,
    };

/// "LKR 2,500.00 / day · LKR 14,000.00 / week" — every rate with its period.
String ratesText(AppLocalizations t, Map<String, dynamic>? rates) {
  final r = rates ?? const {};
  return [
    if (r['day'] != null) t.perDay(formatLkr(r['day'] as String)),
    if (r['week'] != null) t.perWeek(formatLkr(r['week'] as String)),
    if (r['month'] != null) t.perMonth(formatLkr(r['month'] as String)),
    if (r['hour'] != null) t.perHour(formatLkr(r['hour'] as String)),
  ].join(' · ');
}

String ymd(DateTime d) => '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

/// Sri Lanka calendar day (the server counts days in Asia/Colombo, UTC+05:30, no daylight saving).
DateTime colomboToday() {
  final n = DateTime.now().toUtc().add(const Duration(hours: 5, minutes: 30));
  return DateTime(n.year, n.month, n.day);
}

Future<String?> pickDate(BuildContext context, String? current, {DateTime? first}) async {
  final start = first ?? colomboToday();
  final initial = current == null ? start : (DateTime.tryParse(current) ?? start);
  final d = await showDatePicker(
    context: context,
    firstDate: start,
    lastDate: start.add(const Duration(days: 366)),
    initialDate: initial.isBefore(start) ? start : initial,
  );
  return d == null ? null : ymd(d);
}

/// Simple text dialog. Values are kept in a variable, not a controller (a closed dialog must not leave a disposed controller).
Future<String?> askText(BuildContext context, String title, {String? hint, bool required = true, int maxLength = 500, String okLabel = 'OK'}) {
  var value = '';
  return showDialog<String>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(title),
      content: TextField(
        key: const Key('ask-text'),
        autofocus: true,
        maxLength: maxLength,
        maxLines: 3,
        decoration: InputDecoration(hintText: hint),
        onChanged: (v) => value = v,
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(MaterialLocalizations.of(ctx).cancelButtonLabel)),
        FilledButton(
          key: const Key('ask-ok'),
          onPressed: () {
            if (required && value.trim().isEmpty) {
              return;
            }
            Navigator.of(ctx).pop(value.trim());
          },
          child: Text(okLabel),
        ),
      ],
    ),
  );
}

class LabeledLine extends StatelessWidget {
  const LabeledLine(this.label, this.value, {super.key});

  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    if (value == null || value!.isEmpty) {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        SizedBox(width: 130, child: Text(label, style: Theme.of(context).textTheme.bodySmall)),
        Expanded(child: Text(value!)),
      ]),
    );
  }
}
