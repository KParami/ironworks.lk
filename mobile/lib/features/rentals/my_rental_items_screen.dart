import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'my_rental_item_screen.dart';
import 'rental_bookings_screen.dart';
import 'rental_item_form_screen.dart';

/// Equipment this profile rents out (IW-091m). Starting needs the rental role; until it is verified items stay
/// unpublished (the server enforces this too).
class MyRentalItemsScreen extends StatefulWidget {
  const MyRentalItemsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyRentalItemsScreen> createState() => _MyRentalItemsScreenState();
}

class _MyRentalItemsScreenState extends State<MyRentalItemsScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;
  bool _busy = false;
  final _key = IdempotencyKey();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  String _roleStatus() {
    final state = AppScope.of(context);
    final actor = state.actors.where((a) => a['id'] == widget.actorId).firstOrNull ?? const {};
    final roles = (actor['roles'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    return roles.where((r) => r['role'] == 'TOOL_RENTAL_PROVIDER').firstOrNull?['status'] as String? ?? 'none';
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).rentals.myItems(widget.actorId);
      if (mounted) {
        setState(() {
          _items = l;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _start() async {
    final state = AppScope.of(context);
    setState(() => _busy = true);
    try {
      await state.business.activateRole(widget.actorId, 'TOOL_RENTAL_PROVIDER', _key);
      await state.refreshMe();
      await _load();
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

  Future<void> _open(Widget screen) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen));
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final role = _roleStatus();
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: Text(t.myRentalItems)),
      floatingActionButton: role == 'none'
          ? null
          : FloatingActionButton.extended(
              key: const Key('rent-new-item'),
              onPressed: () => _open(RentalItemFormScreen(actorId: widget.actorId)),
              icon: const Icon(Icons.add),
              label: Text(t.addRentalItem),
            ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('my-rent-items'),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (role == 'none')
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(t.rentOutIntro),
                    const SizedBox(height: 8),
                    FilledButton(key: const Key('rent-start-role'), onPressed: _busy ? null : _start, child: Text(t.rentOutStart)),
                  ]),
                ),
              ),
            if (role == 'pending_verification') Card(child: ListTile(leading: const Icon(Icons.hourglass_top), title: Text(t.rentPendingVerification))),
            if (role != 'none')
              ListTile(
                key: const Key('rent-provider-bookings'),
                leading: const Icon(Icons.event_note),
                title: Text(t.rentalBookingsProvider),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => _open(RentalBookingsScreen(actorId: widget.actorId, asProvider: true)),
              ),
            if (items != null && items.isEmpty && role != 'none') Padding(padding: const EdgeInsets.all(8), child: Text(t.noRentalItems)),
            for (final i in items ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('my-rent-${i['id']}'),
                  title: Text(i['title'] as String? ?? ''),
                  subtitle: Text([
                    t.perDay(formatLkr((i['rates'] as Map?)?['day'] as String?)),
                    t.unitsCount('${(i['units'] as List?)?.length ?? 0}'),
                    i['published'] == true ? t.publishedLabel : t.notPublishedLabel,
                    if (i['hidden_reason'] != null) t.hiddenByStaff(i['hidden_reason'] as String),
                  ].join(' · ')),
                  onTap: () => _open(MyRentalItemScreen(actorId: widget.actorId, itemId: i['id'] as String)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
