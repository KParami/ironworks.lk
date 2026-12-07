import 'package:material_ui/material_ui.dart';

import '../../l10n/app_localizations.dart';
import 'rental_common.dart';

final _markup = RegExp('[<>]');
final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');

/// Handover or return record (FR-REN-06/07): condition, accessories, meter, fuel; deposit received at handover.
class RentalRecordForm extends StatefulWidget {
  const RentalRecordForm({super.key, required this.handover});

  final bool handover;

  @override
  State<RentalRecordForm> createState() => _RentalRecordFormState();
}

class _RentalRecordFormState extends State<RentalRecordForm> {
  final _form = GlobalKey<FormState>();
  final Map<String, String> _v = {};

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    Widget field(String k, String label, {int max = 500, int lines = 1, bool required = false, bool money = false}) => TextFormField(
          key: Key('rec-$k'),
          maxLength: max,
          maxLines: lines,
          keyboardType: money ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x.trim(),
          validator: (x) {
            final s = (x ?? '').trim();
            if (required && s.length < 3) {
              return t.fieldRequired;
            }
            if (_markup.hasMatch(s)) {
              return t.adNoMarkup;
            }
            if (money && s.isNotEmpty && !_money.hasMatch(s)) {
              return t.enterPrice;
            }
            return null;
          },
        );
    return Scaffold(
      appBar: AppBar(title: Text(widget.handover ? t.recordHandover : t.recordReturn)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            field('condition_note', t.conditionNote, max: 1000, lines: 4, required: true),
            field('accessories', t.accessories),
            field('meter_reading', t.meterReading, max: 30),
            field('fuel_level', t.fuelLevel, max: 30),
            if (widget.handover) ...[
              field('deposit_received', t.depositReceived, max: 12, money: true),
              Text(t.depositRecordedOnly, style: Theme.of(context).textTheme.bodySmall),
            ],
            const SizedBox(height: 16),
            FilledButton(
              key: const Key('rec-save'),
              onPressed: () {
                if (_form.currentState?.validate() ?? false) {
                  Navigator.of(context).pop(<String, Object?>{for (final e in _v.entries) if (e.value.isNotEmpty) e.key: e.value});
                }
              },
              child: Text(t.save),
            ),
          ]),
        ),
      ),
    );
  }
}

/// Itemised extra charge (FR-REN-07).
class RentalChargeForm extends StatefulWidget {
  const RentalChargeForm({super.key});

  @override
  State<RentalChargeForm> createState() => _RentalChargeFormState();
}

class _RentalChargeFormState extends State<RentalChargeForm> {
  final _form = GlobalKey<FormState>();
  String _kind = 'damage';
  String _desc = '';
  String _amount = '';

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(t.addCharge)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            DropdownButtonFormField<String>(
              key: const Key('charge-kind'),
              initialValue: _kind,
              decoration: InputDecoration(labelText: t.chargeType),
              items: [for (final k in ['late', 'damage', 'fuel', 'cleaning', 'delivery', 'other']) DropdownMenuItem(value: k, child: Text(chargeKindName(t, k)))],
              onChanged: (v) => setState(() => _kind = v ?? 'other'),
            ),
            TextFormField(
              key: const Key('charge-desc'),
              maxLength: 300,
              decoration: InputDecoration(labelText: t.chargeWhat),
              onChanged: (v) => _desc = v.trim(),
              validator: (v) => (v ?? '').trim().length < 3 ? t.fieldRequired : (_markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
            ),
            TextFormField(
              key: const Key('charge-amount'),
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'LKR'),
              onChanged: (v) => _amount = v.trim(),
              validator: (v) => !_money.hasMatch((v ?? '').trim()) || RegExp(r'^0+(\.0+)?$').hasMatch((v ?? '').trim()) ? t.enterPrice : null,
            ),
            const SizedBox(height: 16),
            FilledButton(
              key: const Key('charge-save'),
              onPressed: () {
                if (_form.currentState?.validate() ?? false) {
                  Navigator.of(context).pop(<String, Object?>{'kind': _kind, 'description': _desc, 'amount': _amount});
                }
              },
              child: Text(t.save),
            ),
          ]),
        ),
      ),
    );
  }
}
