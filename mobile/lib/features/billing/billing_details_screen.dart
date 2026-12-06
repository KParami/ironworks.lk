import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Name, email, address and tax number printed on future invoices.
class BillingDetailsScreen extends StatefulWidget {
  const BillingDetailsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<BillingDetailsScreen> createState() => _BillingDetailsScreenState();
}

class _BillingDetailsScreenState extends State<BillingDetailsScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _address = TextEditingController();
  final _tax = TextEditingController();
  bool _loaded = false;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _address.dispose();
    _tax.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final p = await AppScope.of(context).billing.profile(widget.actorId);
      _name.text = p['billing_name'] as String? ?? '';
      _email.text = p['billing_email'] as String? ?? '';
      _address.text = p['address'] as String? ?? '';
      _tax.text = p['tax_id'] as String? ?? '';
      if (mounted) {
        setState(() => _loaded = true);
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
    final billing = AppScope.of(context).billing;
    final messenger = ScaffoldMessenger.of(context);
    final saved = AppLocalizations.of(context).billingSaved;
    final navigator = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    String? opt(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
    try {
      await billing.saveProfile(widget.actorId, {'billing_name': _name.text.trim(), 'billing_email': opt(_email), 'address': opt(_address), 'tax_id': opt(_tax)});
      messenger.showSnackBar(SnackBar(content: Text(saved)));
      navigator.pop();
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
    return Scaffold(
      appBar: AppBar(title: Text(t.billingDetails)),
      body: !_loaded && _error == null
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _form,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (_error != null) ErrorBanner(message: _error!),
                  TextFormField(key: const Key('billing-name'), controller: _name, maxLength: 160, decoration: InputDecoration(labelText: t.billingName), validator: (v) => (v ?? '').trim().length < 2 ? t.billingName : null),
                  TextFormField(key: const Key('billing-email'), controller: _email, maxLength: 190, keyboardType: TextInputType.emailAddress, decoration: InputDecoration(labelText: t.billingEmail)),
                  TextFormField(key: const Key('billing-address'), controller: _address, maxLength: 500, maxLines: 3, decoration: InputDecoration(labelText: t.billingAddress)),
                  TextFormField(key: const Key('billing-tax'), controller: _tax, maxLength: 40, decoration: InputDecoration(labelText: t.billingTaxId)),
                  FilledButton(key: const Key('billing-save'), onPressed: _busy ? null : _save, child: Text(t.billingSave)),
                ],
              ),
            ),
    );
  }
}
