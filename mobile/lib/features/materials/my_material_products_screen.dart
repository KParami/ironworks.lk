import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'material_common.dart';
import 'material_orders_screen.dart';
import 'material_product_form_screen.dart';
import 'my_material_product_screen.dart';

/// Products this profile sells (IW-093m). Starting needs the supplier role; products are published after verification.
class MyMaterialProductsScreen extends StatefulWidget {
  const MyMaterialProductsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyMaterialProductsScreen> createState() => _MyMaterialProductsScreenState();
}

class _MyMaterialProductsScreenState extends State<MyMaterialProductsScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;
  bool _busy = false;
  final _key = IdempotencyKey();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  String _role() {
    final actor = AppScope.of(context).actors.where((a) => a['id'] == widget.actorId).firstOrNull ?? const {};
    final roles = (actor['roles'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    return roles.where((r) => r['role'] == 'MATERIAL_SUPPLIER').firstOrNull?['status'] as String? ?? 'none';
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).materials.myProducts(widget.actorId);
      if (mounted) {
        setState(() {
          _items = l;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _start() async {
    final state = AppScope.of(context);
    setState(() => _busy = true);
    try {
      await state.business.activateRole(widget.actorId, 'MATERIAL_SUPPLIER', _key);
      await state.refreshMe();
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

  Future<void> _open(Widget screen) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen));
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final role = _role();
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: Text(t.myMaterialProducts)),
      floatingActionButton: role == 'none'
          ? null
          : FloatingActionButton.extended(
              key: const Key('mat-new-product'),
              onPressed: () => _open(MaterialProductFormScreen(actorId: widget.actorId)),
              icon: const Icon(Icons.add),
              label: Text(t.addProduct),
            ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('my-mat-products'),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (role == 'none')
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(t.sellMaterialsIntro),
                    const SizedBox(height: 8),
                    FilledButton(key: const Key('mat-start-role'), onPressed: _busy ? null : _start, child: Text(t.sellMaterialsStart)),
                  ]),
                ),
              ),
            if (role == 'pending_verification') Card(child: ListTile(leading: const Icon(Icons.hourglass_top), title: Text(t.rentPendingVerification))),
            if (role != 'none')
              ListTile(
                key: const Key('mat-supplier-orders'),
                leading: const Icon(Icons.receipt_long),
                title: Text(t.ordersForMe),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => _open(MaterialOrdersScreen(actorId: widget.actorId, asSupplier: true)),
              ),
            if (items != null && items.isEmpty && role != 'none') Padding(padding: const EdgeInsets.all(8), child: Text(t.noProductsYet)),
            for (final p in items ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('my-mat-${p['id']}'),
                  title: Text(p['name'] as String? ?? ''),
                  subtitle: Text([
                    productPrice(t, p),
                    t.stockLine('${p['stock']}', unitName(t, p['unit'] as String?)),
                    p['published'] == true ? t.publishedLabel : t.notPublishedLabel,
                    if (p['hidden_reason'] != null) t.hiddenByStaff(p['hidden_reason'] as String),
                  ].join(' · ')),
                  onTap: () => _open(MyMaterialProductScreen(actorId: widget.actorId, productId: p['id'] as String)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
