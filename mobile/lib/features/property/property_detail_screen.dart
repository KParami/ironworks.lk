import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../rentals/rental_common.dart';
import 'property_common.dart';
import 'property_inquiry_screen.dart';
import '../safety/safety_menu.dart';

/// One listing (public shape — never the exact address) with favourite and "ask the owner" (WH-04/05).
class PropertyDetailScreen extends StatefulWidget {
  const PropertyDetailScreen({super.key, required this.actorId, required this.listingId});

  final String actorId;
  final String listingId;

  @override
  State<PropertyDetailScreen> createState() => _PropertyDetailScreenState();
}

class _PropertyDetailScreenState extends State<PropertyDetailScreen> {
  Map<String, dynamic>? _l;
  bool _favorite = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).property;
    try {
      final l = await repo.listing(widget.listingId);
      final favs = await repo.favorites(widget.actorId);
      if (mounted) {
        setState(() {
          _l = l;
          _favorite = favs.any((f) => f['id'] == widget.listingId);
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _toggleFavorite() async {
    final repo = AppScope.of(context).property;
    try {
      await repo.favorite(widget.actorId, widget.listingId, !_favorite);
      if (mounted) {
        setState(() => _favorite = !_favorite);
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _inquire() async {
    final id = await Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => PropertyInquiryFormScreen(actorId: widget.actorId, listing: _l!)));
    if (id != null && mounted) {
      await Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => PropertyInquiryScreen(actorId: widget.actorId, inquiryId: id)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final l = _l;
    final p = (l?['price'] as Map?)?.cast<String, dynamic>() ?? const <String, dynamic>{};
    String money(Object? v) => v == null ? t.prAskOwner : 'LKR ${formatLkr(v as String)}';
    String yes(Object? v) => v == true ? t.prYes : t.prNo;
    return Scaffold(
      appBar: AppBar(
        title: Text(l?['number'] as String? ?? t.prFind),
        actions: [
          if (l != null)
            IconButton(
              key: const Key('pr-fav'),
              tooltip: t.prFavorites,
              icon: Icon(_favorite ? Icons.favorite : Icons.favorite_border),
              onPressed: _toggleFavorite,
            ),
          if (l != null)
            SafetyMenu(actorId: widget.actorId, targetType: 'property_listing', targetId: widget.listingId,
                ownerActorId: (l['owner'] as Map?)?['actor_id'] as String?, ownerName: (l['owner'] as Map?)?['name'] as String?),
        ],
      ),
      body: ListView(
        key: const Key('pr-detail'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) ErrorBanner(message: _error!),
          if (l == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (l != null) ...[
            Text(l['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
            Text('${(l['category'] as Map?)?['title'] ?? ''} · ${purposeLine(t, l)}'),
            Text('${l['town']}, ${(l['district'] as Map?)?['name'] ?? ''} · ${t.prApprox}'),
            Text('${(l['owner'] as Map?)?['name'] ?? ''}${(l['owner'] as Map?)?['verification'] != null ? ' · ${t.prVerified}' : ''} · '
                '${l['lister'] == 'agent' ? t.prAgent : t.prOwner}'),
            const SizedBox(height: 8),
            Text(l['description'] as String? ?? ''),
            const Divider(height: 24),
            Text(t.prPrice, style: Theme.of(context).textTheme.titleMedium),
            Text(priceLine(t, l), key: const Key('pr-price')),
            LabeledLine(t.prDeposit, money(p['deposit'])),
            LabeledLine(t.prAdvance, money(p['advance'])),
            LabeledLine(t.prServiceCharge, money(p['service_charge'])),
            LabeledLine(t.prUpfrontKnown, money(p['upfront_known'])),
            if (p['utilities'] != null) LabeledLine(t.prUtilities, p['utilities'] as String),
            if (p['min_lease_months'] != null) LabeledLine(t.prMinLease, t.prMonths(p['min_lease_months'] as int)),
            if (p['notice_days'] != null) LabeledLine(t.prNotice, t.prDays(p['notice_days'] as int)),
            Text(t.prUnknownCosts, style: Theme.of(context).textTheme.bodySmall),
            const Divider(height: 24),
            Text(t.prFacilities, style: Theme.of(context).textTheme.titleMedium),
            LabeledLine(t.prFloorArea, areaLine(l)),
            if (l['land_area'] != null) LabeledLine(t.prLandArea, '${l['land_area']} ${l['land_unit']}'),
            if (l['clear_height_m'] != null) LabeledLine(t.prClearHeight, '${l['clear_height_m']} m'),
            if (l['road_width_ft'] != null) LabeledLine(t.prRoadWidth, '${l['road_width_ft']} ft'),
            LabeledLine(t.prTruck, yes(l['truck_access'])),
            LabeledLine(t.prDocks, '${l['loading_docks']}'),
            LabeledLine(t.prThreePhase, '${yes(l['three_phase'])}${l['power_kva'] == null ? '' : ' · ${l['power_kva']} kVA'}'),
            LabeledLine(t.prWater, yes(l['water'])),
            LabeledLine(t.prSecurity, yes(l['security'])),
            LabeledLine(t.prOffice, yes(l['office'])),
            LabeledLine(t.prParking, '${l['parking']}'),
            if (l['floor_capacity'] != null) LabeledLine(t.prFloorCapacity, '${l['floor_capacity']} (${t.prOwnerDeclared})'),
            if (l['fire_safety'] != null) LabeledLine(t.prFireSafety, l['fire_safety'] as String),
            if (l['permitted_uses'] != null) LabeledLine(t.prPermittedUses, l['permitted_uses'] as String),
            LabeledLine(t.prAvailableFrom, l['available_from'] as String? ?? ''),
            LabeledLine(t.prOccupancy, occupancyName(t, l['occupancy'] as String?)),
            const SizedBox(height: 8),
            Text(t.prNoGuarantee, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 16),
            if (!['leased', 'unavailable'].contains(l['occupancy']))
              FilledButton.icon(key: const Key('pr-ask'), icon: const Icon(Icons.mail_outline), label: Text(t.prAskOwnerButton), onPressed: _inquire),
          ],
        ],
      ),
    );
  }
}

/// Inquiry form (WH-05): purpose, area, move-in, duration, budget, intended use, message. Sent once (idempotency key).
class PropertyInquiryFormScreen extends StatefulWidget {
  const PropertyInquiryFormScreen({super.key, required this.actorId, required this.listing});

  final String actorId;
  final Map<String, dynamic> listing;

  @override
  State<PropertyInquiryFormScreen> createState() => _PropertyInquiryFormScreenState();
}

class _PropertyInquiryFormScreenState extends State<PropertyInquiryFormScreen> {
  final _form = GlobalKey<FormState>();
  final _key = IdempotencyKey();
  final Map<String, String> _v = {'area_needed': '', 'duration_months': '', 'budget': '', 'intended_use': '', 'message': ''};
  late String _purpose = widget.listing['for_rent'] == true ? 'rent' : 'lease';
  String? _moveIn;
  String? _error;
  bool _busy = false;

  static final _num = RegExp(r'^\d{1,9}(\.\d{1,2})?$');

  Future<void> _send() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final r = await state.property.inquire(widget.actorId, widget.listing['id'] as String, {
        'purpose': _purpose, 'area_needed': opt('area_needed'), 'move_in': _moveIn, 'duration_months': int.tryParse(_v['duration_months']!.trim()),
        'budget': opt('budget'), 'intended_use': _v['intended_use']!.trim(), 'message': opt('message'),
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
    String? check(String? x, {bool required = false, RegExp? re, bool integer = false}) {
      final s = (x ?? '').trim();
      if (required && s.length < 3) {
        return t.fieldRequired;
      }
      if (s.contains(RegExp('[<>]'))) {
        return t.adNoMarkup;
      }
      if (re != null && s.isNotEmpty && !re.hasMatch(s)) {
        return t.enterPrice;
      }
      if (integer && s.isNotEmpty && ((int.tryParse(s) ?? 0) < 1 || int.parse(s) > 600)) {
        return t.prMonthsInvalid;
      }
      return null;
    }

    Widget field(String k, String label, {int max = 300, int lines = 1, bool required = false, RegExp? re, bool integer = false}) => TextFormField(
          key: Key('pi-$k'),
          maxLength: max,
          maxLines: lines,
          keyboardType: re != null || integer ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) => check(x, required: required, re: re, integer: integer),
        );
    return Scaffold(
      appBar: AppBar(title: Text(t.prAskOwnerButton)),
      body: Form(
        key: _form,
        child: ListView(
          key: const Key('pi-form'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            Text(widget.listing['title'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium),
            Wrap(spacing: 8, children: [
              if (widget.listing['for_rent'] == true)
                ChoiceChip(key: const Key('pi-rent'), label: Text(t.prRent), selected: _purpose == 'rent', onSelected: (_) => setState(() => _purpose = 'rent')),
              if (widget.listing['for_lease'] == true)
                ChoiceChip(key: const Key('pi-lease'), label: Text(t.prLease), selected: _purpose == 'lease', onSelected: (_) => setState(() => _purpose = 'lease')),
            ]),
            field('intended_use', t.prIntendedUse, required: true),
            field('area_needed', t.prAreaNeeded(widget.listing['area_unit'] as String? ?? 'sqft'), max: 12, re: _num),
            ListTile(
              key: const Key('pi-movein'),
              contentPadding: EdgeInsets.zero,
              title: Text(t.prMoveIn),
              subtitle: Text(_moveIn ?? '—'),
              trailing: const Icon(Icons.calendar_today),
              onTap: () async {
                final d = await pickDate(context, _moveIn);
                if (d != null) {
                  setState(() => _moveIn = d);
                }
              },
            ),
            field('duration_months', t.prDurationMonths, max: 3, integer: true),
            field('budget', t.prBudget, max: 14, re: _num),
            field('message', t.prMessage, max: 2000, lines: 3),
            Text(t.prInquiryPrivacy, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 16),
            FilledButton(key: const Key('pi-send'), onPressed: _busy ? null : _send, child: Text(t.prSendInquiry)),
          ],
        ),
      ),
    );
  }
}
