import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Create a business account; the signed-in person becomes its first owner (FR-ID-02).
class CreateBusinessScreen extends StatefulWidget {
  const CreateBusinessScreen({super.key});

  @override
  State<CreateBusinessScreen> createState() => _CreateBusinessScreenState();
}

class _CreateBusinessScreenState extends State<CreateBusinessScreen> {
  final _form = GlobalKey<FormState>();
  final _legal = TextEditingController();
  final _trading = TextEditingController();
  final _br = TextEditingController();
  String _type = 'sole_proprietor';
  // One key per attempt: a retry after a network error reuses it, so no duplicate business.
  IdempotencyKey _key = IdempotencyKey();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _legal.dispose();
    _trading.dispose();
    _br.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final state = AppScope.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.business.createBusiness({
        'legal_name': _legal.text.trim(),
        if (_trading.text.trim().isNotEmpty) 'trading_name': _trading.text.trim(),
        'business_type': _type,
        if (_br.text.trim().isNotEmpty) 'br_number': _br.text.trim(),
      }, _key);
      await state.refreshMe();
      if (mounted) {
        Navigator.of(context).pop(true);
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
    final types = {
      'sole_proprietor': t.typeSoleProprietor,
      'partnership': t.typePartnership,
      'private_company': t.typePrivateCompany,
      'public_company': t.typePublicCompany,
      'other': t.typeOther,
    };
    return Scaffold(
      appBar: AppBar(title: Text(t.createBusiness)),
      body: SafeArea(
        child: Form(
          key: _form,
          onChanged: () => _key = IdempotencyKey(), // changed details = a new request
          child: ListView(
            padding: const EdgeInsets.all(24),
            children: [
              TextFormField(
                key: const Key('legal-name'),
                controller: _legal,
                maxLength: 160,
                decoration: InputDecoration(labelText: t.businessLegalName),
                validator: (v) => (v == null || v.trim().length < 2) ? t.requiredField : null,
              ),
              TextFormField(
                controller: _trading,
                maxLength: 160,
                decoration: InputDecoration(labelText: t.businessTradingName),
              ),
              DropdownButtonFormField<String>(
                key: const Key('business-type'),
                initialValue: _type,
                decoration: InputDecoration(labelText: t.businessType),
                items: [for (final e in types.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: (v) => setState(() => _type = v ?? _type),
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _br,
                maxLength: 40,
                decoration: InputDecoration(labelText: t.brNumber),
              ),
              const SizedBox(height: 8),
              if (_error != null) ...[ErrorBanner(message: _error!), const SizedBox(height: 16)],
              FilledButton(
                key: const Key('create-business'),
                onPressed: _busy ? null : _submit,
                child: _busy ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t.create),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
