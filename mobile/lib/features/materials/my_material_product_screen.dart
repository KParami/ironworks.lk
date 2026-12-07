import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'material_common.dart';
import 'material_product_form_screen.dart';

/// Own product: publish switch, stock in/out with a reason, and the stock ledger (FR-MAT-03).
class MyMaterialProductScreen extends StatefulWidget {
  const MyMaterialProductScreen({super.key, required this.actorId, required this.productId});

  final String actorId;
  final String productId;

  @override
  State<MyMaterialProductScreen> createState() => _MyMaterialProductScreenState();
}

class _MyMaterialProductScreenState extends State<MyMaterialProductScreen> {
  Map<String, dynamic>? _p;
  List<Map<String, dynamic>> _ledger = [];
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).materials;
    try {
      final p = await repo.myProduct(widget.actorId, widget.productId);
      final l = await repo.ledger(widget.actorId, widget.productId);
      if (mounted) {
        setState(() {
          _p = p;
          _ledger = l;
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

  Future<void> _adjust() async {
    final repo = AppScope.of(context).materials;
    final data = await showDialog<Map<String, String>>(context: context, builder: (_) => const _StockDialog());
    if (data != null) {
      await _run(() => repo.adjust(widget.actorId, widget.productId, data['change']!, data['reason']!, data['note']));
    }
  }

  String _reasonName(AppLocalizations t, String? r) => switch (r) {
        'restock' => t.reasonRestock,
        'adjust' => t.reasonAdjust,
        'reserve' => t.reasonReserve,
        'release' => t.reasonRelease,
        'return' => t.reasonReturn,
        'damaged' => t.reasonDamaged,
        _ => t.reasonCount,
      };

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).materials;
    final p = _p;
    return Scaffold(
      appBar: AppBar(title: Text((p?['name'] as String?) ?? t.myMaterialProducts), actions: [
        if (p != null)
          IconButton(
            key: const Key('mp-edit'),
            tooltip: t.editProduct,
            icon: const Icon(Icons.edit),
            onPressed: () async {
              await Navigator.of(context).push(MaterialPageRoute<bool>(builder: (_) => MaterialProductFormScreen(actorId: widget.actorId, product: p)));
              await _load();
            },
          ),
      ]),
      body: p == null
          ? (_error != null ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!)]) : const Center(child: CircularProgressIndicator()))
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                key: const Key('my-mat-product'),
                padding: const EdgeInsets.all(16),
                children: [
                  if (_error != null) ErrorBanner(message: _error!),
                  if (p['hidden_reason'] != null) Card(child: ListTile(leading: const Icon(Icons.visibility_off), title: Text(t.hiddenByStaff(p['hidden_reason'] as String)))),
                  SwitchListTile(
                    key: const Key('mp-publish'),
                    title: Text(t.publishedLabel),
                    subtitle: Text(t.publishProductHelp),
                    value: p['published'] == true,
                    onChanged: _busy ? null : (v) => _run(() => repo.publish(widget.actorId, widget.productId, v)),
                  ),
                  Text(productPrice(t, p), style: Theme.of(context).textTheme.titleMedium),
                  Text(t.stockLine('${p['stock']}', unitName(t, p['unit'] as String?)), key: const Key('mp-stock'), style: Theme.of(context).textTheme.titleMedium),
                  const SizedBox(height: 8),
                  FilledButton.icon(key: const Key('mp-adjust'), onPressed: _busy ? null : _adjust, icon: const Icon(Icons.swap_vert), label: Text(t.changeStock)),
                  const Divider(height: 24),
                  Text(t.stockHistory, style: Theme.of(context).textTheme.titleMedium),
                  for (final m in _ledger)
                    ListTile(
                      dense: true,
                      title: Text('${m['change']} → ${m['balance']} · ${_reasonName(t, m['reason'] as String?)}'),
                      subtitle: Text([m['at'] as String? ?? '', m['note'] as String? ?? ''].where((s) => s.isNotEmpty).join(' · ')),
                    ),
                ],
              ),
            ),
    );
  }
}

class _StockDialog extends StatefulWidget {
  const _StockDialog();

  @override
  State<_StockDialog> createState() => _StockDialogState();
}

class _StockDialogState extends State<_StockDialog> {
  String _change = '';
  String _reason = 'restock';
  String _note = '';
  bool _out = false;

  static final _qty = RegExp(r'^\d{1,11}(\.\d{1,3})?$');

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final ok = _qty.hasMatch(_change.trim()) && !RegExp(r'^0+(\.0+)?$').hasMatch(_change.trim());
    return AlertDialog(
      title: Text(t.changeStock),
      content: SingleChildScrollView(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          SegmentedButton<bool>(
            key: const Key('stock-dir'),
            segments: [ButtonSegment(value: false, label: Text(t.stockInLabel)), ButtonSegment(value: true, label: Text(t.stockOutLabel))],
            selected: {_out},
            onSelectionChanged: (s) => setState(() {
              _out = s.first;
              _reason = _out ? 'damaged' : 'restock';
            }),
          ),
          TextField(
            key: const Key('stock-qty'),
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: InputDecoration(labelText: t.quantity),
            onChanged: (v) => setState(() => _change = v),
          ),
          DropdownButtonFormField<String>(
            key: const Key('stock-reason'),
            initialValue: _reason,
            decoration: InputDecoration(labelText: t.reason),
            items: [
              for (final r in _out ? ['damaged', 'adjust', 'count'] : ['restock', 'return', 'adjust', 'count'])
                DropdownMenuItem(value: r, child: Text(switch (r) { 'restock' => t.reasonRestock, 'return' => t.reasonReturn, 'damaged' => t.reasonDamaged, 'adjust' => t.reasonAdjust, _ => t.reasonCount })),
            ],
            onChanged: (v) => setState(() => _reason = v ?? 'adjust'),
          ),
          TextField(key: const Key('stock-note'), maxLength: 300, decoration: InputDecoration(labelText: t.noteOptional), onChanged: (v) => _note = v),
        ]),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: Text(MaterialLocalizations.of(context).cancelButtonLabel)),
        FilledButton(
          key: const Key('stock-save'),
          onPressed: ok
              ? () => Navigator.of(context).pop(<String, String>{
                    'change': '${_out ? '-' : ''}${_change.trim()}',
                    'reason': _reason,
                    if (_note.trim().isNotEmpty) 'note': _note.trim(),
                  })
              : null,
          child: Text(t.save),
        ),
      ],
    );
  }
}
