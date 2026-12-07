import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'material_common.dart';
import 'material_order_screen.dart';

/// My materials orders as a customer, or orders of my products as a supplier.
class MaterialOrdersScreen extends StatefulWidget {
  const MaterialOrdersScreen({super.key, required this.actorId, this.asSupplier = false});

  final String actorId;
  final bool asSupplier;

  @override
  State<MaterialOrdersScreen> createState() => _MaterialOrdersScreenState();
}

class _MaterialOrdersScreenState extends State<MaterialOrdersScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).materials.orders(widget.actorId, asSupplier: widget.asSupplier);
      if (mounted) {
        setState(() {
          _list = l;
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
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(widget.asSupplier ? t.ordersForMe : t.myMaterialOrders)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('mat-orders'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) Text(t.noOrdersYet),
            for (final o in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('mat-o-${o['id']}'),
                  title: Text((o['product'] as Map?)?['name'] as String? ?? ''),
                  subtitle: Text('${o['number']} · ${o['quantity']} ${unitName(t, o['unit'] as String?)} · LKR ${formatLkr(o['total'] as String?)}'),
                  trailing: Text(orderStatusName(t, o['status'] as String?)),
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MaterialOrderScreen(actorId: widget.actorId, orderId: o['id'] as String)));
                    await _load();
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}
