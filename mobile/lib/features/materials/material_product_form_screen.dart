import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/materials_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'material_common.dart';

/// Create or edit a product (FR-MAT-02/03). Stock is changed on the product page, never here.
class MaterialProductFormScreen extends StatefulWidget {
  const MaterialProductFormScreen({super.key, required this.actorId, this.product});

  final String actorId;
  final Map<String, dynamic>? product;

  @override
  State<MaterialProductFormScreen> createState() => _MaterialProductFormScreenState();
}

class _MaterialProductFormScreenState extends State<MaterialProductFormScreen> {
  final _form = GlobalKey<FormState>();
  late final Map<String, String> _v;
  late final Map<String, String> _attrs;
  String? _cat;
  String? _district;
  String _unit = 'piece';
  String _pricing = 'fixed';
  bool _collect = true;
  List<Map<String, dynamic>> _cats = [];
  List<Map<String, dynamic>> _districts = [];
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');
  static final _qty = RegExp(r'^\d{1,11}(\.\d{1,3})?$');
  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    final p = widget.product ?? const {};
    _v = {
      'name': p['name'] as String? ?? '', 'description': p['description'] as String? ?? '', 'brand': p['brand'] as String? ?? '', 'sku': p['sku'] as String? ?? '',
      'price': p['price'] as String? ?? '', 'min_order': p['min_order'] as String? ?? '1', 'low_stock_at': p['low_stock_at'] as String? ?? '',
      'area': p['area'] as String? ?? '', 'delivery_fee': p['delivery_fee'] as String? ?? '', 'delivery_note': p['delivery_note'] as String? ?? '',
    };
    _attrs = {for (final e in ((p['attributes'] as Map?) ?? const {}).entries) '${e.key}': '${e.value}'};
    _cat = (p['category'] as Map?)?['code'] as String?;
    _district = (p['district'] as Map?)?['code'] as String?;
    _unit = p['unit'] as String? ?? 'piece';
    _pricing = p['pricing'] as String? ?? 'fixed';
    _collect = p['collect'] as bool? ?? true;
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'materials');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _cats = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _save() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.materials.saveProduct(widget.actorId, widget.product?['id'] as String?, {
        'category': _cat, 'name': _v['name']!.trim(), 'description': _v['description']!.trim(), 'source_locale': locale,
        'brand': opt('brand'), 'sku': opt('sku'), 'attributes': {for (final e in _attrs.entries) if (e.value.trim().isNotEmpty) e.key: e.value.trim()},
        'unit': _unit, 'pricing': _pricing, 'price': _pricing == 'fixed' ? opt('price') : null, 'min_order': opt('min_order') ?? '1',
        'low_stock_at': opt('low_stock_at'), 'district': _district, 'area': opt('area'), 'collect': _collect,
        'delivery_fee': opt('delivery_fee'), 'delivery_note': opt('delivery_note'),
      });
      nav.pop(true);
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
    String? check(String? x, {bool required = false, int min = 1, RegExp? re}) {
      final s = (x ?? '').trim();
      if (required && s.length < min) {
        return t.fieldRequired;
      }
      if (_markup.hasMatch(s)) {
        return t.adNoMarkup;
      }
      if (re != null && s.isNotEmpty && !re.hasMatch(s)) {
        return re == _money ? t.enterPrice : t.invalidQuantity;
      }
      return null;
    }

    Widget field(String k, String label, {int max = 120, int lines = 1, bool required = false, int min = 1, RegExp? re}) => TextFormField(
          key: Key('mp-$k'),
          initialValue: _v[k],
          maxLength: max,
          maxLines: lines,
          keyboardType: re != null ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) => check(x, required: required, min: min, re: re),
        );
    return Scaffold(
      appBar: AppBar(title: Text(widget.product == null ? t.addProduct : t.editProduct)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          key: const Key('mat-product-form'),
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (_error != null) ErrorBanner(message: _error!),
            DropdownButtonFormField<String>(
              key: const Key('mp-category'),
              initialValue: _cats.any((c) => c['code'] == _cat) ? _cat : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.category),
              items: [for (final c in _cats) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) => setState(() => _cat = v),
              validator: (v) => v == null ? t.fieldRequired : null,
            ),
            field('name', t.productName, required: true, min: 3),
            field('description', t.itemDescription, max: 3000, lines: 4, required: true, min: 10),
            field('brand', t.brand, max: 60),
            field('sku', t.skuCode, max: 40),
            for (final a in MaterialsRepository.attributes)
              TextFormField(
                key: Key('mp-attr-$a'),
                initialValue: _attrs[a],
                maxLength: 60,
                decoration: InputDecoration(labelText: attributeName(t, a)),
                onChanged: (x) => _attrs[a] = x,
                validator: (x) => check(x),
              ),
            DropdownButtonFormField<String>(
              key: const Key('mp-unit'),
              initialValue: _unit,
              decoration: InputDecoration(labelText: t.sellingUnit),
              items: [for (final u in MaterialsRepository.units) DropdownMenuItem(value: u, child: Text(unitName(t, u)))],
              onChanged: (v) => setState(() => _unit = v ?? 'piece'),
            ),
            SegmentedButton<String>(
              key: const Key('mp-pricing'),
              segments: [ButtonSegment(value: 'fixed', label: Text(t.fixedPrice)), ButtonSegment(value: 'quote', label: Text(t.askForPrice))],
              selected: {_pricing},
              onSelectionChanged: (s) => setState(() => _pricing = s.first),
            ),
            if (_pricing == 'fixed') field('price', t.priceEachUnit, max: 12, required: true, re: _money),
            field('min_order', t.minOrder, max: 15, re: _qty),
            field('low_stock_at', t.lowStockAt, max: 15, re: _qty),
            DropdownButtonFormField<String>(
              key: const Key('mp-district'),
              initialValue: _districts.any((d) => d['code'] == _district) ? _district : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            field('area', t.requestArea, max: 60),
            SwitchListTile(key: const Key('mp-collect'), title: Text(t.customersCanCollect), value: _collect, onChanged: (v) => setState(() => _collect = v)),
            field('delivery_fee', t.deliveryFeeHelp, max: 12, re: _money),
            field('delivery_note', t.deliveryNote, max: 500, lines: 2),
            const SizedBox(height: 16),
            FilledButton(key: const Key('mp-save'), onPressed: _busy ? null : _save, child: Text(t.save)),
          ]),
        ),
      ),
    );
  }
}
