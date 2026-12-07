import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/requests_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'quote_thread_screen.dart';
import 'request_common.dart';

/// One request as a provider sees it, with their quote form (send or revise, withdraw) and the conversation (IW-037).
class ProviderRequestScreen extends StatefulWidget {
  const ProviderRequestScreen({super.key, required this.actorId, required this.requestId});

  final String actorId;
  final String requestId;

  @override
  State<ProviderRequestScreen> createState() => _ProviderRequestScreenState();
}

class _ProviderRequestScreenState extends State<ProviderRequestScreen> {
  final _form = GlobalKey<FormState>();
  final _amount = TextEditingController();
  final _unit = TextEditingController();
  final _message = TextEditingController();
  final _start = TextEditingController();
  final _duration = TextEditingController();
  String _basis = 'fixed';
  String _includes = 'both';
  Map<String, dynamic>? _r;
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final c in [_amount, _unit, _message, _start, _duration]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await AppScope.of(context).requests.asProvider(widget.actorId, widget.requestId);
      if (!mounted) {
        return;
      }
      final q = r['my_quote'] as Map<String, dynamic>?;
      setState(() {
        _r = r;
        _error = null;
        if (q != null) {
          _amount.text = q['amount'] as String? ?? '';
          _basis = q['price_basis'] as String? ?? 'fixed';
          _unit.text = q['unit'] as String? ?? '';
          _includes = q['includes'] as String? ?? 'both';
          _message.text = q['message'] as String? ?? '';
          _start.text = q['start_in_days']?.toString() ?? '';
          _duration.text = q['duration_days']?.toString() ?? '';
        }
      });
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _act(Future<Object?> Function() action, String done) async {
    final messenger = ScaffoldMessenger.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
      await _load();
      messenger.showSnackBar(SnackBar(content: Text(done)));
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

  Future<void> _submit() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).requests;
    await _act(
        () => repo.submitQuote(widget.actorId, widget.requestId, {
              'amount': _amount.text.trim().replaceAll(',', ''),
              'price_basis': _basis,
              'unit': _basis == 'per_unit' ? _unit.text.trim() : null,
              'includes': _includes,
              'message': _message.text.trim(),
              'start_in_days': int.tryParse(_start.text.trim()),
              'duration_days': int.tryParse(_duration.text.trim()),
            }),
        t.quoteSent);
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final r = _r;
    if (r == null) {
      return Scaffold(
        appBar: AppBar(),
        body: _error == null ? const Center(child: CircularProgressIndicator()) : ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!)]),
      );
    }
    final q = r['my_quote'] as Map<String, dynamic>?;
    final canEdit = (q == null || q['status'] == 'active') && r['status'] == 'open';
    final repo = AppScope.of(context).requests;
    return Scaffold(
      appBar: AppBar(title: Text(r['title'] as String? ?? '')),
      body: SingleChildScrollView(
        key: const Key('provider-request'),
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (_error != null) ErrorBanner(message: _error!),
          Text('${r['category_title']} · ${(r['district'] as Map?)?['name'] ?? ''}${r['area'] == null ? '' : ' · ${r['area']}'}'),
          Text('${timingName(t, r['timing'] as String?)} · ${budgetText(t, r)} · ${requestStatusName(t, r['status'] as String?)}'),
          Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: Text(r['description'] as String? ?? '')),
          const Divider(),
          if (q != null) ...[
            Text('${t.yourQuote}: ${quotePrice(t, q)} · ${quoteStatusName(t, q['status'] as String?)}', key: const Key('my-quote-status')),
            OutlinedButton.icon(
              key: const Key('pr-messages'),
              icon: const Icon(Icons.chat_bubble_outline),
              label: Text((q['unread'] as int? ?? 0) > 0 ? t.messagesUnread(q['unread'] as int) : t.messagesTitle),
              onPressed: () async {
                await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => QuoteThreadScreen(actorId: widget.actorId, quoteId: q['id'] as String, title: r['title'] as String? ?? '')));
                await _load();
              },
            ),
          ],
          if (canEdit)
            Form(
              key: _form,
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text(q == null ? t.sendQuote : t.reviseQuote, style: Theme.of(context).textTheme.titleMedium),
                TextFormField(
                  key: const Key('pq-amount'),
                  controller: _amount,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: t.priceLkr),
                  validator: (v) {
                    final s = (v ?? '').trim().replaceAll(',', '');
                    return !_money.hasMatch(s) || double.parse(s) <= 0 ? t.enterPrice : null;
                  },
                ),
                DropdownButtonFormField<String>(
                  key: const Key('pq-basis'),
                  initialValue: _basis,
                  decoration: InputDecoration(labelText: t.priceBasis),
                  items: [for (final b in RequestsRepository.quoteBases) DropdownMenuItem(value: b, child: Text(quoteBasisName(t, b)))],
                  onChanged: (v) => setState(() => _basis = v ?? 'fixed'),
                ),
                if (_basis == 'per_unit')
                  TextFormField(
                    key: const Key('pq-unit'),
                    controller: _unit,
                    maxLength: 30,
                    decoration: InputDecoration(labelText: t.unitLabel),
                    validator: (v) => (v ?? '').trim().isEmpty ? t.enterUnit : null,
                  ),
                DropdownButtonFormField<String>(
                  key: const Key('pq-includes'),
                  initialValue: _includes,
                  decoration: InputDecoration(labelText: t.quoteIncludes),
                  items: [
                    DropdownMenuItem(value: 'both', child: Text(t.includesBoth)),
                    DropdownMenuItem(value: 'labour', child: Text(t.includesLabour)),
                    DropdownMenuItem(value: 'material', child: Text(t.includesMaterial)),
                  ],
                  onChanged: (v) => setState(() => _includes = v ?? 'both'),
                ),
                TextFormField(
                  key: const Key('pq-message'),
                  controller: _message,
                  maxLength: 2000,
                  maxLines: 4,
                  decoration: InputDecoration(labelText: t.quoteMessage),
                  validator: (v) => (v ?? '').trim().length < 10 ? t.quoteMessageShort : ((v ?? '').contains(RegExp('[<>]')) ? t.adNoMarkup : null),
                ),
                Row(children: [
                  Expanded(child: TextFormField(key: const Key('pq-start'), controller: _start, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: t.startInDays))),
                  const SizedBox(width: 12),
                  Expanded(child: TextFormField(key: const Key('pq-duration'), controller: _duration, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: t.durationDays))),
                ]),
                const SizedBox(height: 12),
                FilledButton(key: const Key('pq-submit'), onPressed: _busy ? null : _submit, child: Text(q == null ? t.sendQuote : t.reviseQuote)),
                if (q != null)
                  TextButton(
                    key: const Key('pq-withdraw'),
                    onPressed: _busy ? null : () => _act(() => repo.withdraw(widget.actorId, q['id'] as String), t.quoteWithdrawn),
                    child: Text(t.withdrawQuote),
                  ),
              ]),
            ),
        ]),
      ),
    );
  }
}
