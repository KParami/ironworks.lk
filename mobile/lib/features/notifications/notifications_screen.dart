import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../labour/labour_provider_request_screen.dart';
import '../labour/labour_request_screen.dart';
import '../labour/labour_work_screen.dart';
import '../materials/material_order_screen.dart';
import '../property/lease_screens.dart';
import '../property/my_property_listings_screen.dart';
import '../property/property_inquiry_screen.dart';
import '../rentals/rental_booking_screen.dart';
import '../requests/provider_request_screen.dart';
import '../requests/quote_thread_screen.dart';
import '../requests/request_detail_screen.dart';
import '../reviews/my_reviews_screen.dart';
import '../employment/application_screen.dart';
import '../property/property_saved_screens.dart';
import '../employment/job_search_screen.dart';
import '../materials/material_rfq_screens.dart';
import '../../ui/empty_note.dart';

/// In-app notification centre (IW-035): new requests, quotes, decisions, messages and reviews. Tapping opens the item.
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key, required this.actorId, this.embedded = false});

  final String actorId;

  /// Shown inside the bottom-bar tab (no own app bar).
  final bool embedded;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<Map<String, dynamic>>? _items;
  int _unread = 0;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final res = await AppScope.of(context).notifications.list(widget.actorId);
      if (mounted) {
        setState(() {
          _items = (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
          _unread = res['unread'] as int? ?? 0;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  String _text(AppLocalizations t, Map<String, dynamic> n) {
    final d = (n['data'] as Map<String, dynamic>?) ?? const {};
    final title = d['title'] as String? ?? '';
    return switch (n['kind'] as String?) {
      'new_request' => t.notifNewRequest(title),
      'new_quote' => t.notifNewQuote(title),
      'quote_accepted' => t.notifQuoteAccepted(title),
      'quote_declined' => t.notifQuoteDeclined(title),
      'new_message' => t.notifNewMessage(title),
      'new_review' => t.notifNewReview(title, (d['rating'] as int? ?? 0)),
      'review_reply' => t.notifReviewReply,
      'rental_request' => t.notifRentalRequest(title),
      'rental_update' => t.notifRentalUpdate(title),
      'rental_message' => t.notifRentalMessage(title),
      'material_order' => t.notifMaterialOrder(title),
      'material_update' => t.notifMaterialUpdate(title),
      'material_message' => t.notifMaterialMessage(title),
      'material_rfq' => t.notifMaterialRfq(title),
      'material_quote' => t.notifMaterialQuote(title),
      'material_quote_update' => t.notifMaterialQuoteUpdate(title),
      'material_quote_message' => t.notifMaterialQuoteMessage(title),
      'labour_request' => t.notifLabourRequest(title),
      'labour_offer' => t.notifLabourOffer(title),
      'labour_update' => t.notifLabourUpdate(title),
      'labour_message' => t.notifLabourMessage(title),
      'property_inquiry' => t.notifPropertyInquiry(title),
      'property_update' => t.notifPropertyUpdate(title),
      'property_message' => t.notifPropertyMessage(title),
      'lease_update' => t.notifLeaseUpdate(title),
      'job_match' => t.notifJobMatch(title),
      'job_application' => t.notifJobApplication(title),
      'job_update' => t.notifJobUpdate(title),
      'job_message' => t.notifJobMessage(title),
      'report_update' => t.notifReportUpdate(d['number'] as String? ?? ''),
      'saved_search_match' => t.notifSavedSearch((d['count'] as num?)?.toInt() ?? 0, title),
      _ => '',
    };
  }

  Future<void> _open(Map<String, dynamic> n) async {
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final d = (n['data'] as Map<String, dynamic>?) ?? const {};
    await state.notifications.read(widget.actorId, n['id'] as String);
    final requestId = d['request_id'] as String?;
    final quoteId = d['quote_id'] as String?;
    final Widget? screen = switch (n['kind'] as String?) {
      'new_request' || 'quote_accepted' || 'quote_declined' when requestId != null => ProviderRequestScreen(actorId: widget.actorId, requestId: requestId),
      'new_quote' || 'review_reply' when requestId != null => RequestDetailScreen(actorId: widget.actorId, requestId: requestId),
      'new_message' when quoteId != null => QuoteThreadScreen(actorId: widget.actorId, quoteId: quoteId, title: d['title'] as String? ?? ''),
      'new_review' => MyReviewsScreen(actorId: widget.actorId),
      'rental_request' || 'rental_update' || 'rental_message' when d['booking_id'] != null =>
        RentalBookingScreen(actorId: widget.actorId, bookingId: d['booking_id'] as String),
      'material_rfq' when d['rfq_id'] is String => SupplierRfqScreen(actorId: widget.actorId, rfqId: d['rfq_id'] as String),
      'material_quote' when d['rfq_id'] is String => RfqDetailScreen(actorId: widget.actorId, rfqId: d['rfq_id'] as String),
      'material_quote_update' => RfqFeedScreen(actorId: widget.actorId),
      'material_quote_message' => state.providerMode ? RfqFeedScreen(actorId: widget.actorId) : MyRfqsScreen(actorId: widget.actorId),
      'material_order' || 'material_update' || 'material_message' when d['order_id'] != null =>
        MaterialOrderScreen(actorId: widget.actorId, orderId: d['order_id'] as String),
      'lease_update' when d['lease_id'] is String => LeaseScreen(actorId: widget.actorId, leaseId: d['lease_id'] as String),
      'property_inquiry' || 'property_update' || 'property_message' || 'lease_update' when d['inquiry_id'] is String =>
        PropertyInquiryScreen(actorId: widget.actorId, inquiryId: d['inquiry_id'] as String),
      'property_update' => MyPropertyListingsScreen(actorId: widget.actorId),
      'saved_search_match' => SavedSearchesScreen(actorId: widget.actorId),
      'job_match' when d['vacancy_id'] is String => VacancyScreen(actorId: widget.actorId, vacancyId: d['vacancy_id'] as String),
      'job_application' || 'job_update' || 'job_message' when d['application_id'] is String =>
        ApplicationScreen(actorId: widget.actorId, applicationId: d['application_id'] as String),
      'labour_request' when requestId != null => LabourProviderRequestScreen(actorId: widget.actorId, requestId: requestId),
      'labour_offer' when requestId != null => LabourRequestScreen(actorId: widget.actorId, requestId: requestId),
      'labour_update' when requestId != null => LabourWorkScreen(actorId: widget.actorId, requestId: requestId),
      'labour_message' when requestId != null => state.providerMode
          ? LabourProviderRequestScreen(actorId: widget.actorId, requestId: requestId)
          : LabourRequestScreen(actorId: widget.actorId, requestId: requestId),
      _ => null,
    };
    if (screen != null) {
      await nav.push(MaterialPageRoute<void>(builder: (_) => screen));
    }
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final items = _items;
    final body = _error != null
        ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), OutlinedButton(onPressed: _load, child: Text(t.retry))])
        : items == null
            ? const Center(child: CircularProgressIndicator())
            : RefreshIndicator(
                onRefresh: _load,
                child: ListView(
                  key: const Key('notifications'),
                  padding: const EdgeInsets.all(8),
                  children: [
                    if (_unread > 0)
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton(
                          key: const Key('notif-read-all'),
                          onPressed: () async {
                            await AppScope.of(context).notifications.readAll(widget.actorId);
                            await _load();
                          },
                          child: Text(t.markAllRead),
                        ),
                      ),
                    if (items.isEmpty) Padding(padding: const EdgeInsets.all(16), child: EmptyNote(t.noNotifications, key: const Key('notif-empty'), icon: Icons.notifications_none_rounded)),
                    for (final n in items)
                      ListTile(
                        key: Key('notif-${n['id']}'),
                        leading: Icon(n['read'] == true ? Icons.notifications_none : Icons.notifications_active, color: n['read'] == true ? null : Theme.of(context).colorScheme.primary),
                        title: Text(_text(t, n), style: n['read'] == true ? null : const TextStyle(fontWeight: FontWeight.w600)),
                        onTap: () => _open(n),
                      ),
                  ],
                ),
              );
    return widget.embedded ? body : Scaffold(appBar: AppBar(title: Text(t.notificationsTitle)), body: body);
  }
}
