import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'ad_campaign_screen.dart';
import 'ads_common.dart';

/// Create or change a draft/rejected advert (IW-071m). Text in all three languages so every reader sees it
/// in their own language without machine translation. Whole country by default.
class AdEditScreen extends StatefulWidget {
  const AdEditScreen({super.key, required this.actorId, this.campaign});

  final String actorId;
  final Map<String, dynamic>? campaign;

  @override
  State<AdEditScreen> createState() => _AdEditScreenState();
}

class _AdEditScreenState extends State<AdEditScreen> {
  static const _locales = ['en', 'si', 'ta'];
  final _form = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _link = TextEditingController();
  final Map<String, TextEditingController> _headline = {for (final l in _locales) l: TextEditingController()};
  final Map<String, TextEditingController> _body = {for (final l in _locales) l: TextEditingController()};
  final _key = IdempotencyKey();
  List<Map<String, dynamic>>? _placements;
  Map<String, dynamic> _rules = const {};
  String? _placement;
  late DateTime _start;
  late DateTime _end;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _start = DateTime(now.year, now.month, now.day);
    _end = _start.add(const Duration(days: 6));
    final c = widget.campaign;
    if (c != null) {
      _title.text = c['title'] as String? ?? '';
      _link.text = c['link_url'] as String? ?? '';
      _placement = c['placement'] as String?;
      for (final l in _locales) {
        _headline[l]!.text = (c['headline'] as Map?)?[l] as String? ?? '';
        _body[l]!.text = (c['body'] as Map?)?[l] as String? ?? '';
      }
      final s = DateTime.tryParse(c['start_on'] as String? ?? '');
      final e = DateTime.tryParse(c['end_on'] as String? ?? '');
      if (s != null && !s.isBefore(_start)) {
        _start = s;
      }
      if (e != null && !e.isBefore(_start)) {
        _end = e;
      }
    }
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadPlacements());
  }

  @override
  void dispose() {
    for (final c in [_title, _link, ..._headline.values, ..._body.values]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _loadPlacements() async {
    try {
      final res = await AppScope.of(context).ads.placements(widget.actorId);
      final list = res.placements.where((p) => p['for_sale'] == true).toList();
      if (mounted) {
        setState(() {
          _placements = list;
          _rules = res.rules;
          // Fit the default dates to the staff rules.
          if (_days > _maxDays) {
            _end = _start.add(Duration(days: _maxDays - 1));
          }
          if (_days < _minDays) {
            _end = _start.add(Duration(days: _minDays - 1));
          }
          if (!list.any((p) => p['code'] == _placement)) {
            _placement = list.isEmpty ? null : list.first['code'] as String;
          }
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  int get _days => _end.difference(_start).inDays + 1;

  int _rule(String key, int fallback) => (_rules[key] as num?)?.toInt() ?? fallback;

  int get _minDays => _rule('min_days', 1);

  int get _maxDays => _rule('max_days', 365);

  Map<String, dynamic>? get _chosen => _placements?.where((p) => p['code'] == _placement).firstOrNull;

  Future<void> _pickDate(bool start) async {
    final today = DateTime.now();
    final first = DateTime(today.year, today.month, today.day);
    final picked = await showDatePicker(
      context: context,
      initialDate: start ? _start : _end,
      firstDate: start ? first : _start.add(Duration(days: _minDays - 1)),
      lastDate: start ? first.add(const Duration(days: 364)) : _start.add(Duration(days: _maxDays - 1)),
    );
    if (picked != null && mounted) {
      setState(() {
        if (start) {
          _start = picked;
          if (_days < _minDays || _days > _maxDays) {
            _end = _start.add(Duration(days: _minDays - 1));
          }
        } else {
          _end = picked;
        }
      });
    }
  }

  Future<void> _save() async {
    if (!(_form.currentState?.validate() ?? false) || _placement == null) {
      return;
    }
    if (_days < _minDays || _days > _maxDays) {
      setState(() => _error = AppLocalizations.of(context).adDaysRule(_minDays, _maxDays));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final data = <String, Object?>{
      'placement': _placement,
      'title': _title.text.trim(),
      'headline': {for (final l in _locales) l: _headline[l]!.text.trim()},
      'body': {for (final l in _locales) l: _body[l]!.text.trim()},
      'link_url': _link.text.trim().isEmpty ? null : _link.text.trim(),
      'districts': (widget.campaign?['districts'] as List<dynamic>?) ?? const <String>[],
      'start_on': ymd(_start),
      'end_on': ymd(_end),
    };
    try {
      final c = widget.campaign == null
          ? await state.ads.create(widget.actorId, data, _key)
          : await state.ads.update(widget.actorId, widget.campaign!['id'] as String, data);
      if (!mounted) {
        return;
      }
      if (widget.campaign == null) {
        await nav.pushReplacement(MaterialPageRoute<void>(builder: (_) => AdCampaignScreen(actorId: widget.actorId, campaignId: c['id'] as String)));
      } else {
        nav.pop(true);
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

  Widget _priceLine(AppLocalizations t, String perDay) {
    final p = adPrice(perDay, _days, discountFromDays: _rule('discount_from_days', 0), discountPercent: _rule('discount_percent', 0));
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(t.adPriceEstimate(_days, formatLkr(p.net)), key: const Key('ad-price'), style: Theme.of(context).textTheme.titleMedium),
        if (p.discount != '0.00') Text(t.adDiscountApplied(formatLkr(p.discount)), key: const Key('ad-discount')),
      ]),
    );
  }

  String? _validLink(String? v) {
    final s = (v ?? '').trim();
    if (s.isEmpty) {
      return null;
    }
    final uri = Uri.tryParse(s);
    return (uri == null || uri.scheme != 'https' || uri.host.isEmpty) ? AppLocalizations.of(context).adLinkInvalid : null;
  }

  String? _noMarkup(String? v) => (v ?? '').contains(RegExp('[<>]')) ? AppLocalizations.of(context).adNoMarkup : null;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    const names = {'en': 'English', 'si': 'සිංහල', 'ta': 'தமிழ்'};
    final Widget body;
    if (_placements == null && _error == null) {
      body = const Center(child: CircularProgressIndicator());
    } else if (_placements != null && _placements!.isEmpty) {
      body = ListView(padding: const EdgeInsets.all(16), children: [Text(t.adNoPlacements, key: const Key('ad-no-placements'))]);
    } else {
      final chosen = _chosen;
      body = Form(
        key: _form,
        // Not a lazy ListView: every field must stay built so the whole form is validated on Save.
        child: SingleChildScrollView(
          key: const Key('ad-edit'),
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (_error != null) ErrorBanner(message: _error!),
              if (_placements != null)
                DropdownButtonFormField<String>(
                  key: const Key('ad-placement'),
                  initialValue: _placement,
                  decoration: InputDecoration(labelText: t.adPlacement),
                  items: [
                    for (final p in _placements!)
                      DropdownMenuItem(value: p['code'] as String, child: Text(localized(p['name'], Localizations.localeOf(context).languageCode))),
                  ],
                  onChanged: (v) => setState(() => _placement = v),
                ),
              if (chosen != null)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(t.adPlacementInfo('${chosen['image_width']}×${chosen['image_height']}', formatLkr(chosen['price_per_day'] as String?)),
                      style: Theme.of(context).textTheme.bodySmall),
                ),
              TextFormField(
                key: const Key('ad-title'),
                controller: _title,
                maxLength: 120,
                decoration: InputDecoration(labelText: t.adTitleField, helperText: t.adTitleHelp),
                validator: (v) => (v ?? '').trim().length < 2 ? t.adTitleRequired : null,
              ),
              Text(t.adTextHelp, style: Theme.of(context).textTheme.bodySmall),
              for (final l in _locales) ...[
                TextFormField(
                  key: Key('ad-headline-$l'),
                  controller: _headline[l],
                  maxLength: 60,
                  decoration: InputDecoration(labelText: t.adHeadline(names[l]!)),
                  validator: (v) => _noMarkup(v) ?? (l == 'en' && _headline.values.every((c) => c.text.trim().isEmpty) ? t.adHeadlineRequired : null),
                ),
                TextFormField(
                  key: Key('ad-body-$l'),
                  controller: _body[l],
                  maxLength: 140,
                  maxLines: 2,
                  decoration: InputDecoration(labelText: t.adBody(names[l]!)),
                  validator: _noMarkup,
                ),
              ],
              TextFormField(
                key: const Key('ad-link'),
                controller: _link,
                keyboardType: TextInputType.url,
                decoration: InputDecoration(labelText: t.adLink, hintText: 'https://'),
                validator: _validLink,
              ),
              const SizedBox(height: 8),
              Row(children: [
                Expanded(child: OutlinedButton(key: const Key('ad-start'), onPressed: () => _pickDate(true), child: Text(t.adStart(ymd(_start))))),
                const SizedBox(width: 8),
                Expanded(child: OutlinedButton(key: const Key('ad-end'), onPressed: () => _pickDate(false), child: Text(t.adEnd(ymd(_end))))),
              ]),
              const SizedBox(height: 8),
              Text(t.adWholeCountry, style: Theme.of(context).textTheme.bodySmall),
              Text(t.adDaysRule(_minDays, _maxDays), key: const Key('ad-days-rule'), style: Theme.of(context).textTheme.bodySmall),
              if (_rule('discount_from_days', 0) > 0 && _rule('discount_percent', 0) > 0)
                Text(t.adDiscountRule(_rule('discount_percent', 0), _rule('discount_from_days', 0)),
                    key: const Key('ad-discount-rule'), style: Theme.of(context).textTheme.bodySmall),
              if (chosen != null && chosen['price_per_day'] != null) _priceLine(t, chosen['price_per_day'] as String),
              Text(t.adPayFirst, style: Theme.of(context).textTheme.bodySmall),
              if (localized(_rules['terms'], Localizations.localeOf(context).languageCode).isNotEmpty)
                Card(
                  key: const Key('ad-terms'),
                  child: ListTile(title: Text(t.adTerms), subtitle: Text(localized(_rules['terms'], Localizations.localeOf(context).languageCode))),
                ),
              const SizedBox(height: 12),
              FilledButton(
                key: const Key('ad-save'),
                onPressed: _busy ? null : _save,
                child: _busy ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t.adSave),
              ),
            ],
          ),
        ),
      );
    }
    return Scaffold(appBar: AppBar(title: Text(widget.campaign == null ? t.adNew : t.adEdit)), body: body);
  }
}
