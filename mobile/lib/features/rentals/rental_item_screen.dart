import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/photos.dart';
import 'rental_booking_screen.dart';
import 'rental_common.dart';
import '../safety/safety_menu.dart';

/// One item for rent and the booking request (IW-091m, FR-REN-02/04). The price, deposit and extra charges are shown
/// before the request is sent; the server checks again and saves the price with the booking.
class RentalItemScreen extends StatefulWidget {
  const RentalItemScreen({super.key, required this.actorId, required this.itemId});

  final String actorId;
  final String itemId;

  @override
  State<RentalItemScreen> createState() => _RentalItemScreenState();
}

class _RentalItemScreenState extends State<RentalItemScreen> {
  final _form = GlobalKey<FormState>();
  final _key = IdempotencyKey();
  Map<String, dynamic>? _item;
  Map<String, dynamic>? _price;
  List<Map<String, dynamic>> _districts = [];
  String? _start;
  String? _end;
  int _qty = 1;
  bool _delivery = false;
  bool _operator = false;
  String? _site;
  String _area = '';
  String _purpose = '';
  String _access = '';
  String? _error;
  bool _busy = false;

  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final state = AppScope.of(context);
    try {
      final item = await state.rentals.item(widget.itemId);
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _item = item;
          _site ??= (item['district'] as Map?)?['code'] as String?;
          _operator = item['operator'] == 'required';
          _districts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _checkPrice() async {
    if (_start == null || _end == null) {
      return;
    }
    try {
      final p = await AppScope.of(context).rentals.price(widget.itemId, _start!, _end!, _qty);
      if (mounted) {
        setState(() {
          _price = p;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _price = null;
          _error = errorText(context, e);
        });
      }
    }
  }

  Future<void> _submit() async {
    final t = AppLocalizations.of(context);
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    if (_start == null || _end == null) {
      setState(() => _error = t.chooseDates);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final b = await state.rentals.book(widget.actorId, widget.itemId, {
        'start_date': _start, 'end_date': _end, 'quantity': _qty, 'delivery': _delivery, 'with_operator': _operator,
        'site_district': _site, 'site_area': _area.trim().isEmpty ? null : _area.trim(), 'purpose': _purpose.trim(),
        'site_access': _access.trim().isEmpty ? null : _access.trim(),
      }, _key);
      if (mounted) {
        await nav.pushReplacement(MaterialPageRoute<void>(builder: (_) => RentalBookingScreen(actorId: widget.actorId, bookingId: b['id'] as String)));
      }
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

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    final i = _item;
    final p = _price;
    return Scaffold(
      appBar: AppBar(title: Text((i?['title'] as String?) ?? t.rentEquipment), actions: [
        if (i != null)
          SafetyMenu(actorId: widget.actorId, targetType: 'rental_item', targetId: widget.itemId,
              ownerActorId: (i['provider'] as Map?)?['actor_id'] as String?, ownerName: (i['provider'] as Map?)?['name'] as String?),
      ]),
      body: i == null
          ? (_error != null
              ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))])
              : const Center(child: CircularProgressIndicator()))
          : Form(
              key: _form,
              child: SingleChildScrollView(
                key: const Key('rent-item'),
                padding: const EdgeInsets.all(16),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  SamplePhotoHeader(samplePhotoFor('rental', 0, (i['category'] as Map?)?['code'] as String?)),
                  Text(i['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
                  Text(((i['provider'] as Map?)?['name'] as String?) ?? ''),
                  if ((i['provider'] as Map?)?['verification'] != null) Text(t.verifiedLabel, style: TextStyle(color: Theme.of(context).colorScheme.primary)),
                  const SizedBox(height: 8),
                  Text(ratesText(t, (i['rates'] as Map?)?.cast<String, dynamic>()), key: const Key('rent-rates')),
                  LabeledLine(t.deposit, i['deposit'] == null ? null : 'LKR ${formatLkr(i['deposit'] as String)}'),
                  LabeledLine(t.district, [((i['district'] as Map?)?['name'] as String?) ?? '', i['area'] as String? ?? ''].where((s) => s.isNotEmpty).join(' · ')),
                  LabeledLine(t.brandModel, [i['brand'], i['model']].whereType<String>().join(' ')),
                  LabeledLine(t.minDays, '${i['min_days']}'),
                  const SizedBox(height: 8),
                  SelectableText(i['description'] as String? ?? ''),
                  if (i['specs'] != null) ...[const SizedBox(height: 8), SelectableText(i['specs'] as String)],
                  if (i['charges_note'] != null)
                    Card(child: ListTile(leading: const Icon(Icons.info_outline), title: Text(t.extraCharges), subtitle: Text(i['charges_note'] as String))),
                  const Divider(height: 32),
                  Text(t.bookThis, style: Theme.of(context).textTheme.titleMedium),
                  if (_error != null) ErrorBanner(message: _error!),
                  Row(children: [
                    Expanded(
                      child: OutlinedButton(
                        key: const Key('rent-start'),
                        onPressed: () async {
                          final d = await pickDate(context, _start);
                          if (d != null) {
                            setState(() => _start = d);
                            await _checkPrice();
                          }
                        },
                        child: Text(_start ?? t.startDate),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton(
                        key: const Key('rent-end'),
                        onPressed: () async {
                          final d = await pickDate(context, _end ?? _start, first: _start == null ? null : DateTime.parse(_start!));
                          if (d != null) {
                            setState(() => _end = d);
                            await _checkPrice();
                          }
                        },
                        child: Text(_end ?? t.endDate),
                      ),
                    ),
                  ]),
                  DropdownButtonFormField<int>(
                    key: const Key('rent-qty'),
                    initialValue: _qty,
                    decoration: InputDecoration(labelText: t.quantity),
                    items: [for (var n = 1; n <= 10; n++) DropdownMenuItem(value: n, child: Text('$n'))],
                    onChanged: (v) {
                      setState(() => _qty = v ?? 1);
                      _checkPrice();
                    },
                  ),
                  if (p != null)
                    Card(
                      key: const Key('rent-price'),
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(t.rentalTotal(formatLkr(p['rental_amount'] as String?), '${p['days']}'), style: Theme.of(context).textTheme.titleMedium),
                          if (p['deposit_amount'] != null) Text(t.depositToProvider(formatLkr(p['deposit_amount'] as String))),
                          Text(t.unitsFree('${p['available_units']}')),
                          Text(t.payProviderDirectly, style: Theme.of(context).textTheme.bodySmall),
                        ]),
                      ),
                    ),
                  if (i['delivery'] == true)
                    SwitchListTile(key: const Key('rent-delivery'), title: Text(t.needDelivery), value: _delivery, onChanged: (v) => setState(() => _delivery = v)),
                  if (i['operator'] == 'optional')
                    SwitchListTile(key: const Key('rent-operator'), title: Text(t.needOperator), value: _operator, onChanged: (v) => setState(() => _operator = v)),
                  if (i['operator'] == 'required') ListTile(leading: const Icon(Icons.engineering), title: Text(t.operatorIncluded)),
                  DropdownButtonFormField<String>(
                    key: const Key('rent-site'),
                    initialValue: _site,
                    isExpanded: true,
                    decoration: InputDecoration(labelText: t.siteDistrict),
                    items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
                    onChanged: (v) => setState(() => _site = v),
                    validator: (v) => v == null ? t.chooseDistrict : null,
                  ),
                  TextFormField(key: const Key('rent-area'), maxLength: 60, decoration: InputDecoration(labelText: t.requestArea), onChanged: (v) => _area = v),
                  TextFormField(
                    key: const Key('rent-purpose'),
                    maxLength: 500,
                    maxLines: 3,
                    decoration: InputDecoration(labelText: t.rentPurpose),
                    onChanged: (v) => _purpose = v,
                    validator: (v) => (v ?? '').trim().length < 5 ? t.rentPurposeShort : (_markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
                  ),
                  TextFormField(
                    key: const Key('rent-access'),
                    maxLength: 500,
                    decoration: InputDecoration(labelText: t.siteAccess),
                    onChanged: (v) => _access = v,
                    validator: (v) => _markup.hasMatch(v ?? '') ? t.adNoMarkup : null,
                  ),
                  Card(child: ListTile(leading: const Icon(Icons.lock_outline), title: Text(t.requestPrivacyNote))),
                  const SizedBox(height: 8),
                  FilledButton(key: const Key('rent-submit'), onPressed: _busy ? null : _submit, child: Text(t.sendBookingRequest)),
                ]),
              ),
            ),
    );
  }
}
