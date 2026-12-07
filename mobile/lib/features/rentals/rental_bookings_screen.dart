import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'rental_booking_screen.dart';
import 'rental_common.dart';

/// My rental bookings as a customer, or bookings of my equipment as a provider (IW-091m).
class RentalBookingsScreen extends StatefulWidget {
  const RentalBookingsScreen({super.key, required this.actorId, this.asProvider = false});

  final String actorId;
  final bool asProvider;

  @override
  State<RentalBookingsScreen> createState() => _RentalBookingsScreenState();
}

class _RentalBookingsScreenState extends State<RentalBookingsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).rentals.bookings(widget.actorId, asProvider: widget.asProvider);
      if (mounted) {
        setState(() {
          _list = l;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(widget.asProvider ? t.rentalBookingsProvider : t.myRentals)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('rent-bookings'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) Text(t.noRentalsYet),
            for (final b in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('rent-b-${b['id']}'),
                  title: Text((b['item'] as Map?)?['title'] as String? ?? ''),
                  subtitle: Text('${b['number']} · ${b['start_date']} → ${b['end_date']} · LKR ${formatLkr(b['rental_amount'] as String?)}'),
                  trailing: Text(rentalStatusName(t, b['status'] as String?)),
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RentalBookingScreen(actorId: widget.actorId, bookingId: b['id'] as String)));
                    await _load();
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}
