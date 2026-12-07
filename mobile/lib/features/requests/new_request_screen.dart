import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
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
  final _form = GlobalKey<FormState>();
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
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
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
    return Scaffold(
      appBar: AppBar(title: Text(t.newRequest)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          key: const Key('new-request'),
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (_error != null) ErrorBanner(message: _error!),
            Text(widget.categoryTitle, style: Theme.of(context).textTheme.titleMedium),
            Card(child: ListTile(leading: const Icon(Icons.lock_outline), title: Text(t.requestPrivacyNote))),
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
            DropdownButtonFormField<String>(
              key: const Key('nr-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in sorted) DropdownMenuItem(value: d['code'] as String, child: Text(name(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            TextFormField(key: const Key('nr-area'), controller: _area, maxLength: 60, decoration: InputDecoration(labelText: t.requestArea)),
            DropdownButtonFormField<String>(
              key: const Key('nr-timing'),
              initialValue: _timing,
              decoration: InputDecoration(labelText: t.requestWhen),
              items: [for (final x in ['urgent', 'this_week', 'this_month', 'flexible']) DropdownMenuItem(value: x, child: Text(timingName(t, x)))],
              onChanged: (v) => setState(() => _timing = v ?? 'flexible'),
            ),
            Row(children: [
              Expanded(
                child: TextFormField(
                  key: const Key('nr-min'),
                  controller: _min,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: t.budgetFrom),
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
                  validator: (v) => (v ?? '').trim().isNotEmpty && !_money.hasMatch(v!.trim()) ? t.enterPrice : null,
                ),
              ),
            ]),
            const SizedBox(height: 16),
            FilledButton(key: const Key('nr-submit'), onPressed: _busy ? null : _submit, child: Text(t.postRequest)),
          ]),
        ),
      ),
    );
  }
}
