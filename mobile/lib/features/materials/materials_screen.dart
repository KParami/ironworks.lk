import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/empty_note.dart';
import '../../ui/photos.dart';
import 'material_common.dart';
import 'material_compare_screen.dart';
import 'material_product_screen.dart';
import 'material_rfq_screens.dart';
import '../../ui/shop_card.dart';

/// Browse building materials (IW-093m): category, district, words, in stock only.
class MaterialsScreen extends StatefulWidget {
  const MaterialsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MaterialsScreen> createState() => _MaterialsScreenState();
}

class _MaterialsScreenState extends State<MaterialsScreen> {
  List<Map<String, dynamic>>? _items;
  List<Map<String, dynamic>> _cats = [];
  List<Map<String, dynamic>> _districts = [];
  String? _cat;
  String? _district;
  String _q = '';
  bool _inStock = false;
  String? _error;

  /// Products ticked for comparison (IW-102), at most four, kept across searches.
  final List<String> _compare = [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _init());
  }

  Future<void> _init() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'materials');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _cats = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (_) {
      // Filters are optional.
    }
    await _load();
  }

  Future<void> _load() async {
    try {
      final list = await AppScope.of(context).materials.search(category: _cat, district: _district, q: _q.trim(), inStock: _inStock);
      if (mounted) {
        setState(() {
          _items = list;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    final items = _items;
    return Scaffold(
      floatingActionButton: _compare.length < 2
          ? null
          : FloatingActionButton.extended(
              key: const Key('mat-compare'),
              icon: const Icon(Icons.compare_arrows),
              label: Text(t.mcCompareCount(_compare.length)),
              onPressed: () => Navigator.of(context)
                  .push(MaterialPageRoute<void>(builder: (_) => MaterialCompareScreen(actorId: widget.actorId, ids: List.of(_compare)))),
            ),
      appBar: AppBar(title: Text(t.buyMaterials), actions: [
        IconButton(
          key: const Key('mat-rfqs'),
          tooltip: t.rfqMine,
          icon: const Icon(Icons.request_quote_outlined),
          onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyRfqsScreen(actorId: widget.actorId))),
        ),
      ]),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('materials-list'),
          padding: const EdgeInsets.all(16),
          children: [
            TextField(key: const Key('mat-q'), decoration: InputDecoration(labelText: t.searchWord, prefixIcon: const Icon(Icons.search)), onChanged: (v) => _q = v, onSubmitted: (_) => _load()),
            FilterPair(
              first: DropdownButtonFormField<String?>(
              key: const Key('mat-cat'),
              initialValue: _cat,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.category),
              items: [DropdownMenuItem<String?>(value: null, child: Text(t.all)), for (final c in _cats) DropdownMenuItem<String?>(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) {
                setState(() => _cat = v);
                _load();
              },
            ),
              second: DropdownButtonFormField<String?>(
              key: const Key('mat-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [DropdownMenuItem<String?>(value: null, child: Text(t.all)), for (final d in _districts) DropdownMenuItem<String?>(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) {
                setState(() => _district = v);
                _load();
              },
            ),
            ),
            SwitchListTile(
              key: const Key('mat-instock'),
              title: Text(t.inStockOnly),
              value: _inStock,
              onChanged: (v) {
                setState(() => _inStock = v);
                _load();
              },
            ),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (items == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (items != null && items.isEmpty) EmptyNote(t.noMaterialsFound, icon: Icons.search_off),
            for (final p in items ?? const <Map<String, dynamic>>[])
              // Shop card (IW-141): photo, name on up to two lines, the price on its own bold line, then seller and
              // stock in small grey text, compare box on the right. Same keys and taps as the old list row.
              Card(
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  key: Key('mat-item-${p['id']}'),
                  onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MaterialProductScreen(actorId: widget.actorId, productId: p['id'] as String))),
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(12, 12, 4, 12),
                    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      SamplePhoto(samplePhotoFor('material', (items ?? const []).indexOf(p), (p['category'] as Map?)?['code'] as String?), size: 72),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(p['name'] as String? ?? '', maxLines: 2, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                          const SizedBox(height: 4),
                          Text(productPrice(t, p), style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800, color: Theme.of(context).colorScheme.primary)),
                          const SizedBox(height: 4),
                          Text(
                            [
                              (p['supplier'] as Map?)?['name'] as String? ?? '',
                              ((p['district'] as Map?)?['name'] as String?) ?? '',
                              stockStatusName(t, p['stock_status'] as String?),
                            ].where((x) => x.isNotEmpty).join(' · '),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                          ),
                        ]),
                      ),
                      Column(mainAxisSize: MainAxisSize.min, children: [
                        if ((p['supplier'] as Map?)?['verification'] != null)
                          Padding(padding: const EdgeInsets.only(top: 4), child: Icon(Icons.verified, size: 20, color: Theme.of(context).colorScheme.primary, semanticLabel: t.verifiedLabel)),
                        Checkbox(
                          key: Key('mat-cmp-${p['id']}'),
                          semanticLabel: t.mcThis,
                          value: _compare.contains(p['id']),
                          onChanged: !_compare.contains(p['id']) && _compare.length >= 4
                              ? null
                              : (on) => setState(() {
                                    if (on == true) {
                                      _compare.add(p['id'] as String);
                                    } else {
                                      _compare.remove(p['id']);
                                    }
                                  }),
                        ),
                      ]),
                    ]),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
