import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Create or edit an item for rent (FR-REN-01/02). Rates and extra charges are shown to customers before they book.
class RentalItemFormScreen extends StatefulWidget {
  const RentalItemFormScreen({super.key, required this.actorId, this.item});

  final String actorId;
  final Map<String, dynamic>? item;

  @override
  State<RentalItemFormScreen> createState() => _RentalItemFormScreenState();
}

class _RentalItemFormScreenState extends State<RentalItemFormScreen> {
  final _form = GlobalKey<FormState>();
  late final Map<String, String> _v;
  String? _cat;
  String? _district;
  String _condition = 'good';
  String _operator = 'none';
  bool _delivery = false;
  List<Map<String, dynamic>> _cats = [];
  List<Map<String, dynamic>> _districts = [];
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');
  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    final i = widget.item ?? const {};
    final r = (i['rates'] as Map?) ?? const {};
    _v = {
      'title': i['title'] as String? ?? '', 'description': i['description'] as String? ?? '', 'brand': i['brand'] as String? ?? '',
      'model': i['model'] as String? ?? '', 'specs': i['specs'] as String? ?? '', 'area': i['area'] as String? ?? '',
      'rate_day': r['day'] as String? ?? '', 'rate_week': r['week'] as String? ?? '', 'rate_month': r['month'] as String? ?? '',
      'rate_hour': r['hour'] as String? ?? '', 'deposit': i['deposit'] as String? ?? '', 'charges_note': i['charges_note'] as String? ?? '',
      'min_days': '${i['min_days'] ?? 1}',
    };
    _cat = (i['category'] as Map?)?['code'] as String?;
    _district = (i['district'] as Map?)?['code'] as String?;
    _condition = i['condition'] as String? ?? 'good';
    _operator = i['operator'] as String? ?? 'none';
    _delivery = i['delivery'] == true;
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'rental');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _cats = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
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
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.rentals.saveItem(widget.actorId, widget.item?['id'] as String?, {
        'category': _cat, 'title': _v['title']!.trim(), 'description': _v['description']!.trim(), 'source_locale': locale,
        'brand': opt('brand'), 'model': opt('model'), 'specs': opt('specs'), 'condition': _condition, 'district': _district, 'area': opt('area'),
        'delivery': _delivery, 'operator': _operator, 'rate_day': _v['rate_day']!.trim(), 'rate_week': opt('rate_week'), 'rate_month': opt('rate_month'),
        'rate_hour': opt('rate_hour'), 'deposit': opt('deposit'), 'charges_note': opt('charges_note'), 'min_days': int.tryParse(_v['min_days']!) ?? 1,
      });
      nav.pop(true);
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
    Widget field(String k, String label, {int max = 120, int lines = 1, bool required = false, bool money = false, int minLen = 0}) => TextFormField(
          key: Key('ri-$k'),
          initialValue: _v[k],
          maxLength: max,
          maxLines: lines,
          keyboardType: money ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) {
            final s = (x ?? '').trim();
            if (required && s.length < (minLen == 0 ? 1 : minLen)) {
              return t.fieldRequired;
            }
            if (_markup.hasMatch(s)) {
              return t.adNoMarkup;
            }
            if (money && s.isNotEmpty && !_money.hasMatch(s)) {
              return t.enterPrice;
            }
            return null;
          },
        );
    return Scaffold(
      appBar: AppBar(title: Text(widget.item == null ? t.addRentalItem : t.editRentalItem)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          key: const Key('rent-item-form'),
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (_error != null) ErrorBanner(message: _error!),
            DropdownButtonFormField<String>(
              key: const Key('ri-category'),
              initialValue: _cats.any((c) => c['code'] == _cat) ? _cat : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.category),
              items: [for (final c in _cats) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) => setState(() => _cat = v),
              validator: (v) => v == null ? t.fieldRequired : null,
            ),
            field('title', t.itemName, required: true, minLen: 3),
            field('description', t.itemDescription, max: 3000, lines: 4, required: true, minLen: 10),
            field('brand', t.brand, max: 60),
            field('model', t.model, max: 60),
            field('specs', t.specs, max: 1000, lines: 3),
            DropdownButtonFormField<String>(
              key: const Key('ri-condition'),
              initialValue: _condition,
              decoration: InputDecoration(labelText: t.condition),
              items: [
                DropdownMenuItem(value: 'new', child: Text(t.conditionNew)),
                DropdownMenuItem(value: 'good', child: Text(t.conditionGood)),
                DropdownMenuItem(value: 'fair', child: Text(t.conditionFair)),
              ],
              onChanged: (v) => setState(() => _condition = v ?? 'good'),
            ),
            DropdownButtonFormField<String>(
              key: const Key('ri-district'),
              initialValue: _districts.any((d) => d['code'] == _district) ? _district : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            field('area', t.requestArea, max: 60),
            field('rate_day', t.rateDay, max: 12, required: true, money: true),
            field('rate_week', t.rateWeek, max: 12, money: true),
            field('rate_month', t.rateMonth, max: 12, money: true),
            field('rate_hour', t.rateHour, max: 12, money: true),
            field('deposit', t.deposit, max: 12, money: true),
            field('charges_note', t.extraChargesHelp, max: 1000, lines: 3),
            field('min_days', t.minDays, max: 2),
            SwitchListTile(key: const Key('ri-delivery'), title: Text(t.offersDelivery), value: _delivery, onChanged: (v) => setState(() => _delivery = v)),
            DropdownButtonFormField<String>(
              key: const Key('ri-operator'),
              initialValue: _operator,
              decoration: InputDecoration(labelText: t.operator),
              items: [
                DropdownMenuItem(value: 'none', child: Text(t.operatorNone)),
                DropdownMenuItem(value: 'optional', child: Text(t.operatorOptional)),
                DropdownMenuItem(value: 'required', child: Text(t.operatorRequired)),
              ],
              onChanged: (v) => setState(() => _operator = v ?? 'none'),
            ),
            const SizedBox(height: 16),
            FilledButton(key: const Key('ri-save'), onPressed: _busy ? null : _save, child: Text(t.save)),
          ]),
        ),
      ),
    );
  }
}
