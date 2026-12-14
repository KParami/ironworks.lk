import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'material_common.dart';
import 'material_product_screen.dart';

/// Two to four products side by side (IW-102, FR-MAT-04): one row per fact, one column per product.
class MaterialCompareScreen extends StatefulWidget {
  const MaterialCompareScreen({super.key, required this.actorId, required this.ids});

  final String actorId;
  final List<String> ids;

  @override
  State<MaterialCompareScreen> createState() => _MaterialCompareScreenState();
}

class _MaterialCompareScreenState extends State<MaterialCompareScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_items == null && _error == null) {
      _load();
    }
  }

  Future<void> _load() async {
    try {
      final items = await AppScope.of(context).materials.compare(widget.ids);
      if (mounted) {
        setState(() {
          _items = items;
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
    final items = _items;
    String yes(Object? b) => b == true ? t.mcYes : t.mcNo;
    final rows = <(String, String Function(Map<String, dynamic>))>[
      (t.mcBrand, (p) => p['brand'] as String? ?? '—'),
      (t.mcPrice, (p) => productPrice(t, p)),
      (t.mcMinOrder, (p) => '${p['min_order']} ${unitName(t, p['unit'] as String?)}'),
      (t.mcStock, (p) => stockStatusName(t, p['stock_status'] as String?)),
      (t.district, (p) => [(p['district'] as Map?)?['name'] as String? ?? '', p['area'] as String? ?? ''].where((s) => s.isNotEmpty).join(', ')),
      (t.mcCollect, (p) => yes(p['collect'])),
      (t.mcDelivery, (p) => p['delivery_fee'] == null ? t.mcNo : 'LKR ${formatLkr(p['delivery_fee'] as String?)}'),
      (t.mcSupplier, (p) => '${(p['supplier'] as Map?)?['name'] ?? ''}${(p['supplier'] as Map?)?['verification'] != null ? ' ✓' : ''}'),
      (t.mcCompleted, (p) => '${(p['supplier'] as Map?)?['completed_orders'] ?? 0}'),
    ];
    return Scaffold(
      appBar: AppBar(title: Text(t.mcCompare)),
      body: ListView(
        key: const Key('mat-compare-page'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
          if (items == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (items != null && items.length < 2) Text(t.mcPick, key: const Key('mat-compare-few')),
          if (items != null && items.length >= 2) ...[
            Text(t.mcNote, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 8),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: DataTable(
                key: const Key('mat-compare-table'),
                columns: [
                  const DataColumn(label: Text('')),
                  for (final p in items)
                    DataColumn(
                      label: InkWell(
                        key: Key('cmp-open-${p['id']}'),
                        onTap: () => Navigator.of(context)
                            .push(MaterialPageRoute<void>(builder: (_) => MaterialProductScreen(actorId: widget.actorId, productId: p['id'] as String))),
                        child: SizedBox(width: 140, child: Text(p['name'] as String? ?? '', maxLines: 2, overflow: TextOverflow.ellipsis)),
                      ),
                    ),
                ],
                rows: [
                  for (final (label, value) in rows)
                    DataRow(cells: [
                      DataCell(Text(label, style: const TextStyle(fontWeight: FontWeight.w600))),
                      for (final p in items) DataCell(SizedBox(width: 140, child: Text(value(p)))),
                    ]),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}
