import 'package:material_ui/material_ui.dart';

import '../../core/ads_repository.dart';
import '../../core/api_client.dart';
import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/document_picker.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../billing/invoice_screen.dart';
import 'ad_edit_screen.dart';
import 'ads_common.dart';

/// One advert (IW-071m): status, review message, image, send for review, pay the invoice, pause/resume, counts.
/// It runs only after our team approves it and the invoice is paid and checked.
class AdCampaignScreen extends StatefulWidget {
  const AdCampaignScreen({super.key, required this.actorId, required this.campaignId});

  final String actorId;
  final String campaignId;

  @override
  State<AdCampaignScreen> createState() => _AdCampaignScreenState();
}

class _AdCampaignScreenState extends State<AdCampaignScreen> {
  Map<String, dynamic>? _c;
  String? _error;
  bool _busy = false;
  IdempotencyKey _submitKey = IdempotencyKey();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final c = await AppScope.of(context).ads.campaign(widget.actorId, widget.campaignId);
      if (mounted) {
        setState(() {
          _c = c;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _run(Future<Map<String, dynamic>> Function() action, {String? done}) async {
    final messenger = ScaffoldMessenger.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final c = await action();
      if (mounted) {
        setState(() => _c = c);
        if (done != null) {
          messenger.showSnackBar(SnackBar(content: Text(done)));
        }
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

  Future<void> _pickImage() async {
    final state = AppScope.of(context);
    final t = AppLocalizations.of(context);
    try {
      final doc = await state.picker.pick(maxBytes: state.config.maxUploadMb * 1024 * 1024);
      if (doc == null || !mounted) {
        return;
      }
      if (!AdsRepository.imageMimes.contains(doc.mime)) {
        setState(() => _error = t.adImageType);
        return;
      }
      await _run(() => state.ads.setImage(widget.actorId, widget.campaignId, doc), done: t.adImageAdded);
    } on PickerException catch (e) {
      setState(() => _error = e.code == 'too_large' ? t.verificationFileTooLarge : t.verificationPickerUnavailable);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _error = e.code == 'file.rejected' ? t.verificationFileRejected : errorText(context, e));
      }
    }
  }

  Future<void> _confirmCancel() async {
    final t = AppLocalizations.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (d) => AlertDialog(
        content: Text(t.adCancelConfirm),
        actions: [
          TextButton(onPressed: () => Navigator.of(d).pop(false), child: Text(t.cancel)),
          TextButton(key: const Key('ad-cancel-yes'), onPressed: () => Navigator.of(d).pop(true), child: Text(t.adCancel)),
        ],
      ),
    );
    if (ok == true && mounted) {
      await _run(() => AppScope.of(context).ads.cancel(widget.actorId, widget.campaignId));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final c = _c;
    if (c == null) {
      return Scaffold(
        appBar: AppBar(title: Text(t.adsTitle)),
        body: _error == null
            ? const Center(child: CircularProgressIndicator())
            : ListView(padding: const EdgeInsets.all(16), children: [
                ErrorBanner(message: _error!),
                OutlinedButton(onPressed: _load, child: Text(t.retry)),
              ]),
      );
    }
    final status = c['status'] as String? ?? '';
    final editable = status == 'draft' || status == 'rejected';
    final uploadsOn = state.config.moduleOn('file_uploads', state.mode, fallback: false);
    final locale = Localizations.localeOf(context).languageCode;
    final stats = (c['stats'] as Map?) ?? const {};
    return Scaffold(
      appBar: AppBar(title: Text(c['title'] as String? ?? t.adsTitle)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('ad-campaign'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            Text(adStatusName(t, status), key: const Key('ad-status'), style: Theme.of(context).textTheme.titleLarge),
            Text('${c['number']} · ${c['start_on']} – ${c['end_on']}'),
            if (c['price'] != null) Text(c['free'] == true ? t.adFree : 'LKR ${formatLkr(c['price'] as String?)}'),
            if (c['discount'] != null && c['discount'] != '0.00' && c['free'] != true) Text(t.adDiscountApplied(formatLkr(c['discount'] as String?))),
            const SizedBox(height: 8),
            Text(_explain(t, status)),
            if ((c['message'] as String?)?.isNotEmpty == true)
              Card(
                key: const Key('ad-message'),
                color: Theme.of(context).colorScheme.secondaryContainer,
                child: ListTile(title: Text(t.adReviewMessage), subtitle: Text(c['message'] as String)),
              ),
            const Divider(),
            Text(localized(c['headline'], locale), style: Theme.of(context).textTheme.titleMedium),
            if (localized(c['body'], locale).isNotEmpty) Text(localized(c['body'], locale)),
            if ((c['link_url'] as String?)?.isNotEmpty == true) Text(c['link_url'] as String, style: Theme.of(context).textTheme.bodySmall),
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(c['has_creative'] == true ? Icons.image : Icons.image_not_supported_outlined),
              title: Text(c['has_creative'] == true ? t.adImageAdded : t.adImageMissing),
            ),
            if (['active', 'paused', 'ended', 'scheduled'].contains(status))
              Text(t.adStats(stats['impressions'] as int? ?? 0, stats['clicks'] as int? ?? 0), key: const Key('ad-stats')),
            const SizedBox(height: 12),
            if (editable) ...[
              OutlinedButton.icon(
                key: const Key('ad-edit-button'),
                icon: const Icon(Icons.edit_outlined),
                label: Text(t.adEdit),
                onPressed: _busy
                    ? null
                    : () async {
                        final changed = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => AdEditScreen(actorId: widget.actorId, campaign: c)));
                        if (changed == true) {
                          await _load();
                        }
                      },
              ),
              if (uploadsOn)
                OutlinedButton.icon(
                  key: const Key('ad-image'),
                  icon: const Icon(Icons.add_photo_alternate_outlined),
                  label: Text(c['has_creative'] == true ? t.adImageChange : t.adImageAdd),
                  onPressed: _busy ? null : _pickImage,
                )
              else
                Text(t.adUploadsOff, key: const Key('ad-uploads-off')),
              FilledButton(
                key: const Key('ad-submit'),
                onPressed: _busy || c['has_creative'] != true
                    ? null
                    : () => _run(() async {
                          final r = await state.ads.submit(widget.actorId, widget.campaignId, _submitKey);
                          _submitKey = IdempotencyKey();
                          return r;
                        }, done: t.adSubmitted),
                child: Text(t.adSubmit),
              ),
            ],
            if (status == 'awaiting_payment' && c['invoice_id'] != null)
              FilledButton.icon(
                key: const Key('ad-pay'),
                icon: const Icon(Icons.receipt_long_outlined),
                label: Text(t.adPayInvoice),
                onPressed: () async {
                  await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => InvoiceScreen(actorId: widget.actorId, invoiceId: c['invoice_id'] as String)));
                  await _load();
                },
              ),
            if (status == 'active' || status == 'scheduled')
              OutlinedButton(
                key: const Key('ad-pause'),
                onPressed: _busy ? null : () => _run(() => state.ads.setPaused(widget.actorId, widget.campaignId, true)),
                child: Text(t.adPause),
              ),
            if (status == 'paused')
              FilledButton(
                key: const Key('ad-resume'),
                onPressed: _busy ? null : () => _run(() => state.ads.setPaused(widget.actorId, widget.campaignId, false)),
                child: Text(t.adResume),
              ),
            if (editable || status == 'submitted')
              TextButton(key: const Key('ad-cancel'), onPressed: _busy ? null : _confirmCancel, child: Text(t.adCancel)),
          ],
        ),
      ),
    );
  }

  String _explain(AppLocalizations t, String status) => switch (status) {
        'draft' => t.adExplainDraft,
        'submitted' => t.adExplainSubmitted,
        'awaiting_payment' => (_c?['free'] == true) ? t.adExplainFree : t.adExplainPay,
        'rejected' => t.adExplainRejected,
        'scheduled' => t.adExplainScheduled,
        'active' => t.adExplainActive,
        'paused' => t.adExplainPaused,
        'ended' => t.adExplainEnded,
        _ => '',
      };
}
