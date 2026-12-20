import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'billing_details_screen.dart';
import 'invoice_screen.dart';
import '../../ui/empty_note.dart';

String invoiceStatusName(AppLocalizations t, Map<String, dynamic> inv) {
  if (inv['overdue'] == true) {
    return t.invoiceOverdue;
  }
  return switch (inv['status']) {
    'paid' => t.invStatusPaid,
    'cancelled' => t.invStatusCancelled,
    _ => t.invStatusIssued,
  };
}

/// Invoices of the selected profile (BOP-08, IW-074m). Business profiles: owners only (server checks).
class BillingScreen extends StatefulWidget {
  const BillingScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<BillingScreen> createState() => _BillingScreenState();
}

class _BillingScreenState extends State<BillingScreen> {
  List<Map<String, dynamic>>? _invoices;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final list = await AppScope.of(context).billing.invoices(widget.actorId);
      if (mounted) {
        setState(() => _invoices = list);
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _open(String id) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => InvoiceScreen(actorId: widget.actorId, invoiceId: id)));
    if (mounted) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final Widget body;
    if (_error != null) {
      body = ListView(padding: const EdgeInsets.all(16), children: [
        ErrorBanner(message: _error!),
        OutlinedButton(key: const Key('billing-retry'), onPressed: _load, child: Text(t.retry)),
      ]);
    } else if (_invoices == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('billing-screen'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.billingIntro),
            ListTile(
              key: const Key('billing-details-link'),
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.badge_outlined),
              title: Text(t.billingDetails),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => BillingDetailsScreen(actorId: widget.actorId))),
            ),
            const Divider(),
            if (_invoices!.isEmpty) EmptyNote(t.billingNone, key: const Key('billing-empty'), icon: Icons.receipt_long_outlined),
            for (final inv in _invoices!)
              Card(
                child: ListTile(
                  key: Key('invoice-${inv['id']}'),
                  title: Text('${inv['number']}'),
                  subtitle: Text('${invoiceStatusName(t, inv)} · ${t.invoiceDue(inv['due_on'] as String? ?? '')}'),
                  trailing: Text('LKR ${formatLkr(inv['total'] as String?)}'),
                  onTap: () => _open(inv['id'] as String),
                ),
              ),
          ],
        ),
      );
    }
    return Scaffold(appBar: AppBar(title: Text(t.billingTitle)), body: body);
  }
}
