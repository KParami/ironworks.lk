import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/app_icon.dart';
import '../../ui/illustrations.dart';
import '../employment/job_search_screen.dart';
import '../labour/labour_requests_screen.dart';
import '../materials/material_orders_screen.dart';
import '../property/property_inquiries_screen.dart';
import '../rentals/rental_bookings_screen.dart';
import '../requests/my_requests_screen.dart';

/// "Your activity" on Home (IW-148): one card per thing still going on — open jobs and the quotes waiting on them,
/// orders, rentals, warehouse questions, worker requests, job applications, new messages. Only cards with something
/// in them are shown; with nothing going on the section is not shown at all. Numbers come from GET /me/summary.
class HomeSummary extends StatefulWidget {
  const HomeSummary({super.key, required this.onMessages});

  final VoidCallback onMessages;

  @override
  State<HomeSummary> createState() => _HomeSummaryState();
}

class _HomeSummaryState extends State<HomeSummary> {
  Map<String, dynamic>? _data;
  String? _loadedFor;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final id = _actorId();
    if (id != null && id != _loadedFor) {
      _loadedFor = id;
      _load();
    }
  }

  String? _actorId() {
    final state = AppScope.of(context);
    return (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
  }

  Future<void> _load() async {
    final id = _actorId();
    if (id == null) {
      return;
    }
    try {
      final res = await AppScope.of(context).api.get('/me/summary', headers: {'X-Actor-Id': id});
      if (mounted) {
        setState(() => _data = res['data'] as Map<String, dynamic>?);
      }
    } catch (_) {
      // Home still works without the numbers: the section simply stays hidden.
    }
  }

  int _n(String key) => (_data?[key] as num?)?.toInt() ?? 0;

  Future<void> _open(Widget Function(String actorId) page) async {
    final id = _actorId();
    if (id == null) {
      return;
    }
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page(id)));
    await _load(); // back on Home: show the new numbers
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final cards = <Widget>[
      if (_n('requests_open') > 0)
        _SummaryCard(
          key: const Key('sum-requests'),
          picture: 'requests',
          count: _n('requests_open'),
          label: t.sumRequests,
          note: _n('quotes_waiting') > 0 ? t.sumQuotesWaiting(_n('quotes_waiting')) : null,
          onTap: () => _open((id) => MyRequestsScreen(actorId: id)),
        ),
      if (_n('orders_active') > 0)
        _SummaryCard(key: const Key('sum-orders'), picture: 'orders', count: _n('orders_active'), label: t.sumOrders, onTap: () => _open((id) => MaterialOrdersScreen(actorId: id))),
      if (_n('bookings_active') > 0)
        _SummaryCard(key: const Key('sum-bookings'), picture: 'bookings', count: _n('bookings_active'), label: t.sumBookings, onTap: () => _open((id) => RentalBookingsScreen(actorId: id))),
      if (_n('inquiries_open') > 0)
        _SummaryCard(
          key: const Key('sum-inquiries'),
          picture: 'keys',
          count: _n('inquiries_open'),
          label: t.sumInquiries,
          onTap: () => _open((id) => PropertyInquiriesScreen(actorId: id, owner: false)),
        ),
      if (_n('labour_open') > 0)
        _SummaryCard(key: const Key('sum-labour'), picture: 'workers', count: _n('labour_open'), label: t.sumLabour, onTap: () => _open((id) => LabourRequestsScreen(actorId: id))),
      if (_n('applications_active') > 0)
        _SummaryCard(
          key: const Key('sum-applications'),
          picture: 'jobs',
          count: _n('applications_active'),
          label: t.sumApplications,
          onTap: () => _open((id) => MyApplicationsScreen(actorId: id)),
        ),
      if (_n('unread') > 0) _SummaryCard(key: const Key('sum-unread'), picture: 'bell', count: _n('unread'), label: t.sumUnread, onTap: widget.onMessages),
    ];
    if (cards.isEmpty) {
      return const SizedBox.shrink();
    }
    return Column(key: const Key('home-summary'), crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      SectionTitle(t.homeAtAGlance),
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: LayoutBuilder(builder: (context, box) {
          const gap = 10.0;
          final w = (box.maxWidth - gap) / 2;
          return Wrap(spacing: gap, runSpacing: gap, children: [for (final c in cards) SizedBox(width: w, child: c)]);
        }),
      ),
    ]);
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({super.key, required this.picture, required this.count, required this.label, this.note, required this.onTap});

  final String picture;
  final int count;
  final String label;
  final String? note;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    return Semantics(
      button: true,
      label: '$count $label${note == null ? '' : ', $note'}',
      excludeSemantics: true,
      child: Material(
        color: dark ? theme.colorScheme.surfaceContainerHigh : Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: BorderSide(color: theme.colorScheme.outlineVariant)),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(18),
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              AppIcon(picture, size: 34),
              const SizedBox(width: 10),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('$count', style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800, height: 1.0)),
                  const SizedBox(height: 2),
                  Text(label, maxLines: 2, overflow: TextOverflow.ellipsis, style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                  if (note != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 2),
                      child: Text(note!, maxLines: 2, overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.primary, fontWeight: FontWeight.w700)),
                    ),
                ]),
              ),
            ]),
          ),
        ),
      ),
    );
  }
}
