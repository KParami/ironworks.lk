import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'rental_common.dart';
import 'rental_item_form_screen.dart';

/// Own item: publish switch, physical units (private serials), unit checks and calendar blocks (FR-REN-03/08).
class MyRentalItemScreen extends StatefulWidget {
  const MyRentalItemScreen({super.key, required this.actorId, required this.itemId});

  final String actorId;
  final String itemId;

  @override
  State<MyRentalItemScreen> createState() => _MyRentalItemScreenState();
}

class _MyRentalItemScreenState extends State<MyRentalItemScreen> {
  Map<String, dynamic>? _item;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final i = await AppScope.of(context).rentals.myItem(widget.actorId, widget.itemId);
      if (mounted) {
        setState(() {
          _item = i;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _run(Future<Object?> Function() f) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await f();
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _addUnit() async {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).rentals;
    final code = await askText(context, t.unitCode, hint: 'W-01', maxLength: 30);
    if (code == null || !mounted) {
      return;
    }
    final serial = await askText(context, t.unitSerial, hint: t.serialPrivate, required: false, maxLength: 60);
    if (serial == null) {
      return;
    }
    await _run(() => repo.addUnit(widget.actorId, widget.itemId, code, serial.isEmpty ? null : serial));
  }

  Future<void> _block(String unitId) async {
    final repo = AppScope.of(context).rentals;
    final start = await pickDate(context, null);
    if (start == null || !mounted) {
      return;
    }
    final end = await pickDate(context, start, first: DateTime.parse(start));
    if (end != null) {
      await _run(() => repo.block(widget.actorId, unitId, 'maintenance', start, end, null));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).rentals;
    final i = _item;
    final units = (i?['units'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text((i?['title'] as String?) ?? t.myRentalItems), actions: [
        if (i != null)
          IconButton(
            key: const Key('ri-edit'),
            tooltip: t.editRentalItem,
            icon: const Icon(Icons.edit),
            onPressed: () async {
              await Navigator.of(context).push(MaterialPageRoute<bool>(builder: (_) => RentalItemFormScreen(actorId: widget.actorId, item: i)));
              await _load();
            },
          ),
      ]),
      body: i == null
          ? (_error != null ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!)]) : const Center(child: CircularProgressIndicator()))
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                key: const Key('my-rent-item'),
                padding: const EdgeInsets.all(16),
                children: [
                  if (_error != null) ErrorBanner(message: _error!),
                  if (i['hidden_reason'] != null) Card(child: ListTile(leading: const Icon(Icons.visibility_off), title: Text(t.hiddenByStaff(i['hidden_reason'] as String)))),
                  SwitchListTile(
                    key: const Key('ri-publish'),
                    title: Text(t.publishedLabel),
                    subtitle: Text(t.publishHelp),
                    value: i['published'] == true,
                    onChanged: _busy ? null : (v) => _run(() => repo.publish(widget.actorId, widget.itemId, v)),
                  ),
                  Text(ratesText(t, (i['rates'] as Map?)?.cast<String, dynamic>())),
                  const Divider(),
                  Row(children: [
                    Expanded(child: Text(t.unitsLabel, style: Theme.of(context).textTheme.titleMedium)),
                    TextButton.icon(key: const Key('ri-add-unit'), onPressed: _busy ? null : _addUnit, icon: const Icon(Icons.add), label: Text(t.addUnit)),
                  ]),
                  if (units.isEmpty) Text(t.noUnitsYet),
                  for (final u in units)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('${u['code']} · ${unitStatusName(t, u['status'] as String?)}', style: Theme.of(context).textTheme.titleSmall),
                          if (u['serial'] != null) Text(t.serialShown(u['serial'] as String), style: Theme.of(context).textTheme.bodySmall),
                          for (final b in (u['blocks'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>())
                            Row(children: [
                              Expanded(child: Text('${b['start_date']} → ${b['end_date']} · ${b['kind'] == 'booking' ? t.blockBooking : t.blockMaintenance}')),
                              if (b['kind'] != 'booking')
                                IconButton(
                                  key: Key('block-del-${b['id']}'),
                                  tooltip: t.removeBlock,
                                  icon: const Icon(Icons.close),
                                  onPressed: _busy ? null : () => _run(() => repo.releaseBlock(widget.actorId, b['id'] as String)),
                                ),
                            ]),
                          Wrap(spacing: 8, children: [
                            if (u['status'] == 'needs_check' || u['status'] == 'maintenance')
                              FilledButton(
                                key: Key('unit-clear-${u['id']}'),
                                onPressed: _busy
                                    ? null
                                    : () async {
                                        final n = await askText(context, t.unitCheckDone, hint: t.unitCheckHint);
                                        if (n != null) {
                                          await _run(() => repo.clearUnit(widget.actorId, u['id'] as String, n));
                                        }
                                      },
                                child: Text(t.unitCheckDone),
                              ),
                            if (u['status'] == 'available')
                              OutlinedButton(key: Key('unit-block-${u['id']}'), onPressed: _busy ? null : () => _block(u['id'] as String), child: Text(t.blockDays)),
                            if (u['status'] != 'retired')
                              TextButton(
                                key: Key('unit-retire-${u['id']}'),
                                onPressed: _busy ? null : () => _run(() => repo.updateUnit(widget.actorId, u['id'] as String, {'status': 'retired'})),
                                child: Text(t.retireUnit),
                              ),
                          ]),
                        ]),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}
