import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/photos.dart';
import '../rentals/rental_common.dart';
import 'material_common.dart';
import 'material_order_screen.dart';
import '../safety/safety_menu.dart';

/// One product and a direct order (FR-MAT-06). The total (goods + delivery) is shown before ordering; the server
/// reserves the stock and saves the price.
class MaterialProductScreen extends StatefulWidget {
  const MaterialProductScreen({super.key, required this.actorId, required this.productId});

  final String actorId;
  final String productId;

  @override
  State<MaterialProductScreen> createState() => _MaterialProductScreenState();
}

class _MaterialProductScreenState extends State<MaterialProductScreen> {
  final _form = GlobalKey<FormState>();
  final _key = IdempotencyKey();
  Map<String, dynamic>? _p;
  List<Map<String, dynamic>> _districts = [];
  String _qty = '';
  String _fulfil = 'collect';
  String? _site;
  String _area = '';
  String? _neededBy;
  String _note = '';
  String? _error;
  bool _busy = false;

  static final _qtyRe = RegExp(r'^\d{1,11}(\.\d{1,3})?$');
  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final state = AppScope.of(context);
    try {
      final p = await state.materials.product(widget.productId);
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _p = p;
          _site ??= (p['district'] as Map?)?['code'] as String?;
          _fulfil = p['collect'] == true ? 'collect' : 'deliver';
          _qty = p['min_order'] as String? ?? '1';
          _districts = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  /// Exact cents: price × quantity (thousandths), rounded half up, like the server.
  int? _goodsCents() {
    final p = _p;
    if (p == null || p['pricing'] != 'fixed' || !_qtyRe.hasMatch(_qty.trim())) {
      return null;
    }
    int milli(String s) {
      final parts = s.split('.');
      return int.parse(parts[0]) * 1000 + (parts.length > 1 ? int.parse(parts[1].padRight(3, '0')) : 0);
    }

    int cents(String s) {
      final parts = s.split('.');
      return int.parse(parts[0]) * 100 + (parts.length > 1 ? int.parse(parts[1].padRight(2, '0')) : 0);
    }

    return (cents(p['price'] as String) * milli(_qty.trim()) + 500) ~/ 1000;
  }

  Future<void> _submit() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final o = await state.materials.order(widget.actorId, widget.productId, {
        'quantity': _qty.trim(), 'fulfilment': _fulfil, 'site_district': _site, 'site_area': _area.trim().isEmpty ? null : _area.trim(),
        'needed_by': _neededBy, 'note': _note.trim().isEmpty ? null : _note.trim(),
      }, _key);
      if (mounted) {
        await nav.pushReplacement(MaterialPageRoute<void>(builder: (_) => MaterialOrderScreen(actorId: widget.actorId, orderId: o['id'] as String)));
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
    final p = _p;
    final goods = _goodsCents();
    final fee = _fulfil == 'deliver' && p?['delivery_fee'] != null ? _cents(p!['delivery_fee'] as String) : 0;
    final attrs = (p?['attributes'] as Map?)?.cast<String, dynamic>() ?? const {};
    return Scaffold(
      appBar: AppBar(title: Text((p?['name'] as String?) ?? t.buyMaterials), actions: [
        if (p != null)
          SafetyMenu(actorId: widget.actorId, targetType: 'material_product', targetId: widget.productId,
              ownerActorId: (p['supplier'] as Map?)?['actor_id'] as String?, ownerName: (p['supplier'] as Map?)?['name'] as String?),
      ]),
      body: p == null
          ? (_error != null
              ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))])
              : const Center(child: CircularProgressIndicator()))
          : Form(
              key: _form,
              child: SingleChildScrollView(
                key: const Key('mat-product'),
                padding: const EdgeInsets.all(16),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  SamplePhotoHeader(samplePhotoFor('material', 0, (p['category'] as Map?)?['code'] as String?)),
                  Text(p['name'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
                  Text(((p['supplier'] as Map?)?['name'] as String?) ?? ''),
                  if ((p['supplier'] as Map?)?['verification'] != null) Text(t.verifiedLabel, style: TextStyle(color: Theme.of(context).colorScheme.primary)),
                  const SizedBox(height: 8),
                  Text(productPrice(t, p), key: const Key('mat-price'), style: Theme.of(context).textTheme.titleMedium),
                  Text(stockStatusName(t, p['stock_status'] as String?)),
                  LabeledLine(t.brand, p['brand'] as String?),
                  for (final e in attrs.entries) LabeledLine(attributeName(t, e.key), '${e.value}'),
                  LabeledLine(t.minOrder, '${p['min_order']} ${unitName(t, p['unit'] as String?)}'),
                  LabeledLine(t.district, [((p['district'] as Map?)?['name'] as String?) ?? '', p['area'] as String? ?? ''].where((s) => s.isNotEmpty).join(' · ')),
                  LabeledLine(t.deliveryFee, p['delivery_fee'] == null ? t.noDelivery : 'LKR ${formatLkr(p['delivery_fee'] as String)}'),
                  LabeledLine(t.deliveryNote, p['delivery_note'] as String?),
                  const SizedBox(height: 8),
                  SelectableText(p['description'] as String? ?? ''),
                  const Divider(height: 32),
                  if (p['pricing'] != 'fixed')
                    Card(child: ListTile(leading: const Icon(Icons.chat_outlined), title: Text(t.askForPriceHelp)))
                  else if (p['stock_status'] == 'out')
                    Card(child: ListTile(leading: const Icon(Icons.inventory_2_outlined), title: Text(t.stockOut)))
                  else ...[
                    Text(t.orderThis, style: Theme.of(context).textTheme.titleMedium),
                    if (_error != null) ErrorBanner(message: _error!),
                    TextFormField(
                      key: const Key('mat-qty'),
                      initialValue: _qty,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: InputDecoration(labelText: '${t.quantity} (${unitName(t, p['unit'] as String?)})', helperText: t.availableNow('${p['available']}')),
                      onChanged: (v) => setState(() => _qty = v),
                      validator: (v) => _qtyRe.hasMatch((v ?? '').trim()) ? null : t.invalidQuantity,
                    ),
                    if (p['collect'] == true && p['delivery_fee'] != null)
                      SegmentedButton<String>(
                        key: const Key('mat-fulfil'),
                        segments: [ButtonSegment(value: 'collect', label: Text(t.collectMyself)), ButtonSegment(value: 'deliver', label: Text(t.deliverToSite))],
                        selected: {_fulfil},
                        onSelectionChanged: (s) => setState(() => _fulfil = s.first),
                      ),
                    DropdownButtonFormField<String>(
                      key: const Key('mat-site'),
                      initialValue: _site,
                      isExpanded: true,
                      decoration: InputDecoration(labelText: t.siteDistrict),
                      items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
                      onChanged: (v) => setState(() => _site = v),
                      validator: (v) => v == null ? t.chooseDistrict : null,
                    ),
                    TextFormField(key: const Key('mat-area'), maxLength: 60, decoration: InputDecoration(labelText: t.requestArea), onChanged: (v) => _area = v),
                    OutlinedButton(
                      key: const Key('mat-needed'),
                      onPressed: () async {
                        final d = await pickDate(context, _neededBy);
                        if (d != null) {
                          setState(() => _neededBy = d);
                        }
                      },
                      child: Text(_neededBy == null ? t.neededBy : '${t.neededBy}: $_neededBy'),
                    ),
                    TextFormField(
                      key: const Key('mat-note'),
                      maxLength: 500,
                      decoration: InputDecoration(labelText: t.noteOptional),
                      onChanged: (v) => _note = v,
                      validator: (v) => _markup.hasMatch(v ?? '') ? t.adNoMarkup : null,
                    ),
                    if (goods != null)
                      Card(
                        key: const Key('mat-total'),
                        child: Padding(
                          padding: const EdgeInsets.all(12),
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(t.goodsAmount(formatLkr(_money(goods)))),
                            if (fee > 0) Text(t.deliveryFeeLine(formatLkr(_money(fee)))),
                            Text(t.orderTotal(formatLkr(_money(goods + fee))), style: Theme.of(context).textTheme.titleMedium),
                            Text(t.paySupplierDirectly, style: Theme.of(context).textTheme.bodySmall),
                          ]),
                        ),
                      ),
                    const SizedBox(height: 8),
                    FilledButton(key: const Key('mat-submit'), onPressed: _busy ? null : _submit, child: Text(t.placeOrder)),
                  ],
                ]),
              ),
            ),
    );
  }

  static int _cents(String s) {
    final parts = s.split('.');
    return int.parse(parts[0]) * 100 + (parts.length > 1 ? int.parse(parts[1].padRight(2, '0')) : 0);
  }

  static String _money(int cents) => '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';
}
