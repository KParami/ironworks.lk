import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/step_form.dart';
import 'request_common.dart';
import 'request_detail_screen.dart';

/// Describe a job for one service (IW-032). District and area only — never a phone number or exact address.
class NewRequestScreen extends StatefulWidget {
  const NewRequestScreen({super.key, required this.actorId, required this.category, required this.categoryTitle});

  final String actorId;
  final String category;
  final String categoryTitle;

  @override
  State<NewRequestScreen> createState() => _NewRequestScreenState();
}

class _NewRequestScreenState extends State<NewRequestScreen> {
  final _title = TextEditingController();
  final _desc = TextEditingController();
  final _area = TextEditingController();
  final _min = TextEditingController();
  final _max = TextEditingController();
  final _key = IdempotencyKey();
  String? _district;
  String _timing = 'flexible';
  List<Map<String, dynamic>> _districts = [];
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');
  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadDistricts());
  }

  @override
  void dispose() {
    for (final c in [_title, _desc, _area, _min, _max]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _loadDistricts() async {
    try {
      final geo = await AppScope.of(context).providers.districts();
      if (mounted) {
        setState(() => _districts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()]);
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _submit() async {
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final r = await state.requests.create(widget.actorId, {
        'category': widget.category,
        'title': _title.text.trim(),
        'description': _desc.text.trim(),
        'source_locale': locale,
        'district': _district,
        'area': _area.text.trim().isEmpty ? null : _area.text.trim(),
        'timing': _timing,
        'budget_min': _min.text.trim().isEmpty ? null : _min.text.trim(),
        'budget_max': _max.text.trim().isEmpty ? null : _max.text.trim(),
      }, _key);
      if (mounted) {
        await nav.pushReplacement(MaterialPageRoute<void>(builder: (_) => RequestDetailScreen(actorId: widget.actorId, requestId: r['id'] as String)));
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
    final locale = Localizations.localeOf(context).languageCode;
    String name(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    final sorted = [..._districts]..sort((a, b) => name(a).compareTo(name(b)));
    String? districtName() {
      for (final d in sorted) {
        if (d['code'] == _district) {
          return name(d);
        }
      }
      return null;
    }

    final budget = [_min.text.trim(), _max.text.trim()].where((x) => x.isNotEmpty).join(' – ');
    // Three short steps (IW-153): what, where and when, budget and check. Same fields and checks as before.
    return Scaffold(
      appBar: AppBar(title: Text(t.newRequest)),
      body: StepForm(
        key: const Key('new-request'),
        submitKey: const Key('nr-submit'),
        submitLabel: t.postRequest,
        busy: _busy,
        onSubmit: _submit,
        header: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (_error != null) ErrorBanner(message: _error!),
          Text(widget.categoryTitle, style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
        ]),
        steps: [
          FormStep(title: t.nrStepWhat, icon: Icons.edit_note_rounded, children: [
            Card(child: ListTile(leading: const Icon(Icons.lock_outline), title: Text(t.requestPrivacyNote))),
            const SizedBox(height: 8),
            TextFormField(
              key: const Key('nr-title'),
              controller: _title,
              maxLength: 120,
              decoration: InputDecoration(labelText: t.requestTitle),
              validator: (v) => (v ?? '').trim().length < 5 ? t.requestTitleShort : (_markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
            ),
            TextFormField(
              key: const Key('nr-desc'),
              controller: _desc,
              maxLength: 3000,
              maxLines: 5,
              decoration: InputDecoration(labelText: t.requestDescribe),
              validator: (v) => (v ?? '').trim().length < 20 ? t.requestDescribeShort : (_markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
            ),
          ]),
          FormStep(title: t.nrStepWhere, icon: Icons.place_outlined, children: [
            DropdownButtonFormField<String>(
              key: const Key('nr-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in sorted) DropdownMenuItem(value: d['code'] as String, child: Text(name(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            const SizedBox(height: 12),
            TextFormField(key: const Key('nr-area'), controller: _area, maxLength: 60, decoration: InputDecoration(labelText: t.requestArea)),
            const SizedBox(height: 4),
            Text(t.requestWhen, style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 8),
            Wrap(key: const Key('nr-timing'), spacing: 8, runSpacing: 8, children: [
              for (final x in ['urgent', 'this_week', 'this_month', 'flexible'])
                ChoiceChip(key: Key('nr-timing-$x'), label: Text(timingName(t, x)), selected: _timing == x, onSelected: (_) => setState(() => _timing = x)),
            ]),
          ]),
          FormStep(title: t.nrStepBudget, icon: Icons.payments_outlined, children: [
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(
                child: TextFormField(
                  key: const Key('nr-min'),
                  controller: _min,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: t.budgetFrom),
                  onChanged: (_) => setState(() {}),
                  validator: (v) => (v ?? '').trim().isNotEmpty && !_money.hasMatch(v!.trim()) ? t.enterPrice : null,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: TextFormField(
                  key: const Key('nr-max'),
                  controller: _max,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: t.budgetTo),
                  onChanged: (_) => setState(() {}),
                  validator: (v) => (v ?? '').trim().isNotEmpty && !_money.hasMatch(v!.trim()) ? t.enterPrice : null,
                ),
              ),
            ]),
            const SizedBox(height: 16),
            // Check before sending.
            Card(
              key: const Key('nr-summary'),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(t.nrCheck, style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800)),
                  const SizedBox(height: 8),
                  Text(_title.text.trim(), style: Theme.of(context).textTheme.titleMedium),
                  Text([districtName() ?? '', _area.text.trim(), timingName(t, _timing)].where((x) => x.isNotEmpty).join(' · ')),
                  if (budget.isNotEmpty) Text('LKR $budget'),
                ]),
              ),
            ),
          ]),
        ],
      ),
    );
  }
}
