import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../rentals/rental_common.dart';
import 'labour_common.dart';

/// New labour request: several skills × number of workers, district/area only (never the exact site), dates and hours (FR-LAB-03).
class LabourRequestFormScreen extends StatefulWidget {
  const LabourRequestFormScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<LabourRequestFormScreen> createState() => _LabourRequestFormScreenState();
}

class _LabourRequestFormScreenState extends State<LabourRequestFormScreen> {
  final _form = GlobalKey<FormState>();
  final _key = IdempotencyKey();
  final Map<String, String> _v = {'title': '', 'description': '', 'area': '', 'hours': '', 'facilities': '', 'safety': '', 'budget_day_rate': '', 'qualifications': ''};
  String _shift = 'day';
  bool _urgent = false;
  bool _longTerm = false;
  final Set<String> _provides = {};
  final List<({String? skill, int quantity})> _positions = [(skill: null, quantity: 1)];
  String? _district;
  String? _start;
  String? _end;
  List<Map<String, dynamic>> _skills = [];
  List<Map<String, dynamic>> _districts = [];
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');
  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'labour');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _skills = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _save() async {
    final t = AppLocalizations.of(context);
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final skills = _positions.map((p) => p.skill).toList();
    if (skills.contains(null) || skills.toSet().length != skills.length) {
      setState(() => _error = t.labSkillsInvalid);
      return;
    }
    if (_start == null || _end == null || _end!.compareTo(_start!) < 0) {
      setState(() => _error = t.labDatesInvalid);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final r = await state.labour.createRequest(widget.actorId, {
        'title': _v['title']!.trim(), 'description': _v['description']!.trim(), 'source_locale': locale,
        'positions': [for (final p in _positions) {'skill': p.skill, 'quantity': p.quantity}],
        'district': _district, 'area': opt('area'), 'start_date': _start, 'end_date': _end, 'hours': _v['hours']!.trim(),
        'facilities': opt('facilities'), 'safety': opt('safety'), 'budget_day_rate': opt('budget_day_rate'),
        'shift': _shift, 'urgent': _urgent, 'long_term': _longTerm, 'qualifications': opt('qualifications'),
        'provides': [for (final p in const ['transport', 'meals', 'accommodation']) if (_provides.contains(p)) p],
      }, _key);
      nav.pop(r['id'] as String?);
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
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    String? check(String? x, {bool required = false, int min = 1, RegExp? re}) {
      final s = (x ?? '').trim();
      if (required && s.length < min) {
        return t.fieldRequired;
      }
      if (_markup.hasMatch(s)) {
        return t.adNoMarkup;
      }
      if (re != null && s.isNotEmpty && !re.hasMatch(s)) {
        return t.enterPrice;
      }
      return null;
    }

    Widget field(String k, String label, {int max = 120, int lines = 1, bool required = false, int min = 1, RegExp? re}) => TextFormField(
          key: Key('lr-$k'),
          initialValue: _v[k],
          maxLength: max,
          maxLines: lines,
          keyboardType: re != null ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) => check(x, required: required, min: min, re: re),
        );
    return Scaffold(
      appBar: AppBar(title: Text(t.labNewRequest)),
      body: Form(
        key: _form,
        child: ListView(
          key: const Key('lab-form'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            field('title', t.requestTitle, required: true, min: 5),
            field('description', t.labDescription, max: 3000, lines: 4, required: true, min: 10),
            Text(t.labWorkersNeeded, style: Theme.of(context).textTheme.titleMedium),
            for (var i = 0; i < _positions.length; i++)
              Row(children: [
                Expanded(
                  child: DropdownButtonFormField<String>(
                    key: Key('lr-skill-$i'),
                    initialValue: _positions[i].skill,
                    isExpanded: true,
                    decoration: InputDecoration(labelText: t.labSkill),
                    items: [for (final c in _skills) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
                    onChanged: (v) => setState(() => _positions[i] = (skill: v, quantity: _positions[i].quantity)),
                  ),
                ),
                IconButton(
                  key: Key('lr-minus-$i'),
                  tooltip: t.labFewer,
                  icon: const Icon(Icons.remove_circle_outline),
                  onPressed: _positions[i].quantity > 1 ? () => setState(() => _positions[i] = (skill: _positions[i].skill, quantity: _positions[i].quantity - 1)) : null,
                ),
                Text('${_positions[i].quantity}', key: Key('lr-qty-$i')),
                IconButton(
                  key: Key('lr-plus-$i'),
                  tooltip: t.labMore,
                  icon: const Icon(Icons.add_circle_outline),
                  onPressed: _positions[i].quantity < 50 ? () => setState(() => _positions[i] = (skill: _positions[i].skill, quantity: _positions[i].quantity + 1)) : null,
                ),
                if (_positions.length > 1)
                  IconButton(tooltip: t.labRemoveSkill, icon: const Icon(Icons.close), onPressed: () => setState(() => _positions.removeAt(i))),
              ]),
            if (_positions.length < 10)
              TextButton.icon(
                key: const Key('lr-add-skill'),
                icon: const Icon(Icons.add),
                label: Text(t.labAddSkill),
                onPressed: () => setState(() => _positions.add((skill: null, quantity: 1))),
              ),
            DropdownButtonFormField<String>(
              key: const Key('lr-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            field('area', t.requestArea, max: 60),
            ListTile(
              key: const Key('lr-start'),
              contentPadding: EdgeInsets.zero,
              title: Text(t.startDate),
              subtitle: Text(_start ?? '—'),
              trailing: const Icon(Icons.calendar_today),
              onTap: () async {
                final d = await pickDate(context, _start);
                if (d != null) {
                  setState(() => _start = d);
                }
              },
            ),
            ListTile(
              key: const Key('lr-end'),
              contentPadding: EdgeInsets.zero,
              title: Text(t.endDate),
              subtitle: Text(_end ?? '—'),
              trailing: const Icon(Icons.calendar_today),
              onTap: () async {
                final d = await pickDate(context, _end ?? _start, first: _start == null ? null : DateTime.tryParse(_start!));
                if (d != null) {
                  setState(() => _end = d);
                }
              },
            ),
            field('hours', t.labHours, max: 40, required: true),
            field('facilities', t.labFacilities, max: 500, lines: 2),
            field('safety', t.labSafety, max: 500, lines: 2),
            field('budget_day_rate', t.labBudget, max: 12, re: _money),
            Text(t.labShift, style: Theme.of(context).textTheme.titleSmall),
            Wrap(spacing: 6, children: [
              for (final sh in const ['day', 'night'])
                ChoiceChip(key: Key('lr-shift-$sh'), label: Text(shiftName(t, sh)), selected: _shift == sh, onSelected: (_) => setState(() => _shift = sh)),
            ]),
            field('qualifications', t.labQualifications, max: 500, lines: 2),
            Text(t.labProvides, style: Theme.of(context).textTheme.titleSmall),
            Wrap(spacing: 6, children: [
              for (final p in const ['transport', 'meals', 'accommodation'])
                FilterChip(
                  key: Key('lr-prov-$p'),
                  label: Text(providesName(t, p)),
                  selected: _provides.contains(p),
                  onSelected: (on) => setState(() => on ? _provides.add(p) : _provides.remove(p)),
                ),
            ]),
            SwitchListTile(key: const Key('lr-urgent'), contentPadding: EdgeInsets.zero, title: Text(t.labUrgent), subtitle: Text(t.labUrgentHelp),
                value: _urgent, onChanged: (v) => setState(() => _urgent = v)),
            SwitchListTile(key: const Key('lr-long'), contentPadding: EdgeInsets.zero, title: Text(t.labLongTerm), value: _longTerm, onChanged: (v) => setState(() => _longTerm = v)),
            Text(t.labPaymentNote, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 16),
            FilledButton(key: const Key('lr-save'), onPressed: _busy ? null : _save, child: Text(t.postRequest)),
          ],
        ),
      ),
    );
  }
}
