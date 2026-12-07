// Uint8List comes through material_ui (Flutter foundation re-exports it).
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/document_picker.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'billing_screen.dart';

/// One invoice: items, totals, payments, bank details and "I have paid" (bank transfer + slip).
class InvoiceScreen extends StatefulWidget {
  const InvoiceScreen({super.key, required this.actorId, required this.invoiceId});

  final String actorId;
  final String invoiceId;

  @override
  State<InvoiceScreen> createState() => _InvoiceScreenState();
}

class _InvoiceScreenState extends State<InvoiceScreen> {
  Map<String, dynamic>? _inv;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final inv = await AppScope.of(context).billing.invoice(widget.actorId, widget.invoiceId);
      if (mounted) {
        setState(() {
          _inv = inv;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _pay() async {
    final inv = _inv!;
    final sent = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _PaySheet(
        actorId: widget.actorId,
        invoiceId: widget.invoiceId,
        owed: outstanding(inv['total'] as String, inv['paid_total'] as String),
        methods: [for (final m in (inv['payment_methods'] as List<dynamic>? ?? const [])) (m as Map<String, dynamic>)['code'] as String],
      ),
    );
    if (sent == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(AppLocalizations.of(context).paySent)));
      await _load();
    }
  }

  String _payStatus(AppLocalizations t, String s) => switch (s) {
        'confirmed' => t.payStatusConfirmed,
        'rejected' => t.payStatusRejected,
        _ => t.payStatusSubmitted,
      };

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final inv = _inv;
    if (inv == null) {
      return Scaffold(
        appBar: AppBar(title: Text(t.billingTitle)),
        body: _error != null ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), OutlinedButton(onPressed: _load, child: Text(t.retry))]) : const Center(child: CircularProgressIndicator()),
      );
    }
    final lines = (inv['lines'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final payments = (inv['payments'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final methods = (inv['payment_methods'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final hasOpen = payments.any((p) => p['status'] == 'submitted');
    final canPay = inv['status'] == 'issued' && !hasOpen && methods.isNotEmpty;
    final loc = Localizations.localeOf(context).languageCode;
    final cn = inv['credit_note'] as Map<String, dynamic>?;
    return Scaffold(
      appBar: AppBar(title: Text(inv['number'] as String? ?? '')),
      body: ListView(
        key: const Key('invoice-screen'),
        padding: const EdgeInsets.all(16),
        children: [
          Text(invoiceStatusName(t, inv), key: const Key('invoice-status'), style: Theme.of(context).textTheme.titleMedium),
          Text(t.invoiceDue(inv['due_on'] as String? ?? '')),
          if (cn != null) Text(t.creditNote(cn['number'] as String? ?? '')),
          const SizedBox(height: 12),
          Text(t.invoiceLines, style: Theme.of(context).textTheme.titleSmall),
          for (final l in lines)
            ListTile(
              dense: true,
              contentPadding: EdgeInsets.zero,
              title: Text(l['description'] as String? ?? ''),
              subtitle: Text('${l['quantity']} × ${formatLkr(l['unit_price'] as String?)}'),
              trailing: Text(formatLkr(l['line_total'] as String?)),
            ),
          const Divider(),
          _Row(t.invoiceTotal, 'LKR ${formatLkr(inv['total'] as String?)}', bold: true),
          _Row(t.invoicePaid, 'LKR ${formatLkr(inv['paid_total'] as String?)}'),
          if (inv['status'] == 'issued') _Row(t.invoiceOutstanding, 'LKR ${formatLkr(outstanding(inv['total'] as String, inv['paid_total'] as String))}', key: const Key('invoice-outstanding')),
          for (final p in payments)
            ListTile(
              key: Key('payment-${p['id']}'),
              contentPadding: EdgeInsets.zero,
              leading: Icon(p['status'] == 'confirmed' ? Icons.check_circle : (p['status'] == 'rejected' ? Icons.cancel_outlined : Icons.hourglass_top)),
              title: Text('LKR ${formatLkr(p['amount'] as String?)} · ${_payStatus(t, p['status'] as String? ?? '')}'),
              subtitle: Text([
                p['reference'] as String? ?? '',
                if (p['receipt_number'] != null) t.receiptNo(p['receipt_number'] as String),
                if (p['message'] != null) p['message'] as String,
              ].join('\n')),
            ),
          if (inv['status'] == 'issued') ...[
            const Divider(),
            Text(t.howToPay, style: Theme.of(context).textTheme.titleSmall),
            if (methods.isEmpty) Text(t.noPaymentMethods, key: const Key('no-methods')),
            for (final m in methods) _MethodCard(actorId: widget.actorId, method: m, locale: loc),
          ],
          const SizedBox(height: 12),
          if (canPay) FilledButton.icon(key: const Key('i-have-paid'), icon: const Icon(Icons.receipt_long), label: Text(t.iHavePaid), onPressed: _pay),
        ],
      ),
    );
  }
}

String paymentMethodName(AppLocalizations t, String code) => switch (code) {
      'cash_deposit' => t.payCashDeposit,
      'lankaqr' => t.payLankaQr,
      _ => t.payBankTransfer,
    };

/// One payment method staff switched on: bank details, or the LankaQR code (fetched with the payer's sign-in).
class _MethodCard extends StatefulWidget {
  const _MethodCard({required this.actorId, required this.method, required this.locale});

  final String actorId;
  final Map<String, dynamic> method;
  final String locale;

  @override
  State<_MethodCard> createState() => _MethodCardState();
}

class _MethodCardState extends State<_MethodCard> {
  Future<Uint8List>? _qr;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (widget.method['code'] == 'lankaqr' && _qr == null) {
      _qr = AppScope.of(context).billing.lankaQr(widget.actorId);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final code = widget.method['code'] as String? ?? '';
    final extra = (widget.method['extra'] as Map<String, dynamic>?) ?? const {};
    final instructions = ((widget.method['instructions'] as Map<String, dynamic>?)?[widget.locale] as String?) ?? '';
    return Card(
      key: Key('method-$code'),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(paymentMethodName(t, code), style: Theme.of(context).textTheme.titleSmall),
            if (code == 'lankaqr') ...[
              if ((extra['merchant_name'] as String? ?? '').isNotEmpty) Text(extra['merchant_name'] as String),
              FutureBuilder<Uint8List>(
                future: _qr,
                builder: (context, snap) => snap.hasData
                    ? Center(child: Image.memory(snap.data!, key: const Key('lankaqr-image'), width: 220, height: 220, gaplessPlayback: true))
                    : (snap.hasError ? Text(t.genericError) : const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()))),
              ),
              Text(t.lankaQrHint),
            ] else
              SelectableText('${extra['account_name'] ?? ''}\n${extra['bank'] ?? ''} ${extra['branch'] ?? ''}\n${extra['account_number'] ?? ''}', key: Key('bank-details-$code')),
            if (instructions.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 6), child: Text(instructions)),
          ],
        ),
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row(this.label, this.value, {super.key, this.bold = false});

  final String label;
  final String value;
  final bool bold;

  @override
  Widget build(BuildContext context) {
    final style = bold ? Theme.of(context).textTheme.titleMedium : null;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(children: [Expanded(child: Text(label, style: style)), Text(value, style: style)]),
    );
  }
}

class _PaySheet extends StatefulWidget {
  const _PaySheet({required this.actorId, required this.invoiceId, required this.owed, required this.methods});

  final String actorId;
  final String invoiceId;
  final String owed;
  final List<String> methods;

  @override
  State<_PaySheet> createState() => _PaySheetState();
}

class _PaySheetState extends State<_PaySheet> {
  final _form = GlobalKey<FormState>();
  late final _amount = TextEditingController(text: widget.owed);
  final _reference = TextEditingController();
  late String _method = widget.methods.first;
  DateTime _date = DateTime.now();
  String? _slipId;
  String? _slipName;
  bool _busy = false;
  String? _error;
  final IdempotencyKey _key = IdempotencyKey();

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    super.dispose();
  }

  String get _dateText => '${_date.year}-${_date.month.toString().padLeft(2, '0')}-${_date.day.toString().padLeft(2, '0')}';

  Future<void> _attach() async {
    final state = AppScope.of(context);
    final t = AppLocalizations.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final doc = await state.picker.pick(maxBytes: state.config.maxUploadMb * 1024 * 1024);
      if (doc != null) {
        if (!DocumentPicker.allowedMimes.contains(doc.mime)) {
          throw ApiException(status: 422, code: 'file.rejected', message: '');
        }
        final id = await state.billing.uploadSlip(widget.actorId, doc);
        setState(() {
          _slipId = id;
          _slipName = doc.name;
        });
      }
    } on PickerException catch (e) {
      setState(() => _error = e.code == 'too_large' ? t.verificationFileTooLarge : t.verificationPickerUnavailable);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _error = e.code == 'file.rejected' ? t.verificationFileRejected : errorText(context, e));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _send() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final billing = AppScope.of(context).billing;
    final navigator = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await billing.submitPayment(widget.actorId, widget.invoiceId,
          method: _method, amount: _amount.text.trim(), paidOn: _dateText, reference: _reference.text, slipFileId: _slipId, key: _key);
      navigator.pop(true);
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
    final state = AppScope.of(context);
    final uploadsOn = state.config.moduleOn('file_uploads', state.mode, fallback: false);
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.of(context).viewInsets.bottom + 16),
      child: Form(
        key: _form,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(t.iHavePaid, style: Theme.of(context).textTheme.titleLarge),
              if (_error != null) ErrorBanner(message: _error!),
              DropdownButtonFormField<String>(
                key: const Key('pay-method'),
                initialValue: _method,
                decoration: InputDecoration(labelText: t.payMethod),
                items: [for (final m in widget.methods) DropdownMenuItem(value: m, child: Text(paymentMethodName(t, m)))],
                onChanged: _busy ? null : (v) => setState(() => _method = v ?? _method),
              ),
              TextFormField(
                key: const Key('pay-amount'),
                controller: _amount,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: t.payAmount),
                validator: (v) => RegExp(r'^\d{1,12}(\.\d{1,2})?$').hasMatch((v ?? '').trim()) ? null : t.payAmount,
              ),
              ListTile(
                key: const Key('pay-date'),
                contentPadding: EdgeInsets.zero,
                title: Text(t.payDate),
                subtitle: Text(_dateText),
                trailing: const Icon(Icons.calendar_today),
                onTap: _busy
                    ? null
                    : () async {
                        final picked = await showDatePicker(context: context, initialDate: _date, firstDate: DateTime.now().subtract(const Duration(days: 365)), lastDate: DateTime.now());
                        if (picked != null) {
                          setState(() => _date = picked);
                        }
                      },
              ),
              TextFormField(
                key: const Key('pay-reference'),
                controller: _reference,
                maxLength: 80,
                decoration: InputDecoration(labelText: t.payReference),
                validator: (v) => (v ?? '').trim().length < 3 ? t.payReference : null,
              ),
              if (uploadsOn)
                TextButton.icon(
                  key: const Key('pay-attach'),
                  icon: const Icon(Icons.attach_file),
                  label: Text(_slipName ?? t.payAttachSlip),
                  onPressed: _busy ? null : _attach,
                ),
              const SizedBox(height: 8),
              FilledButton(key: const Key('pay-send'), onPressed: _busy ? null : _send, child: Text(t.paySend)),
              if (_busy) const Padding(padding: EdgeInsets.only(top: 8), child: LinearProgressIndicator()),
            ],
          ),
        ),
      ),
    );
  }
}
