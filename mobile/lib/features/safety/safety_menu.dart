import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../core/safety_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

String reportReasonName(AppLocalizations t, String r) => switch (r) {
      'scam' => t.sfReasonScam,
      'fee_request' => t.sfReasonFee,
      'fake' => t.sfReasonFake,
      'unsafe' => t.sfReasonUnsafe,
      'abusive' => t.sfReasonAbusive,
      'discrimination' => t.sfReasonDiscrimination,
      'spam' => t.sfReasonSpam,
      'wrong_info' => t.sfReasonWrongInfo,
      _ => t.sfReasonOther,
    };

/// "⋮" menu for a listing, profile or conversation (TRUST5-05): report it, block its owner / the other side.
/// Shown only while the `safety` module is on and never on the person's own content.
class SafetyMenu extends StatelessWidget {
  const SafetyMenu({super.key, required this.actorId, required this.targetType, required this.targetId, this.ownerActorId, this.ownerName, this.conversationKind});

  /// Menu for a two-party conversation; the server works out who the other side is.
  const SafetyMenu.conversation({super.key, required this.actorId, required String kind, required String id, this.ownerName})
      : targetType = 'conversation',
        targetId = id,
        ownerActorId = null,
        conversationKind = kind;

  final String actorId;
  final String targetType;
  final String targetId;
  final String? ownerActorId;
  final String? ownerName;
  final String? conversationKind;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final mode = state.providerMode ? 'provider' : 'customer';
    if (!state.config.moduleOn('safety', mode, fallback: false) || ownerActorId == actorId) {
      return const SizedBox.shrink();
    }
    return PopupMenuButton<String>(
      key: const Key('sf-menu'),
      tooltip: t.sfMore,
      onSelected: (v) async {
        if (v == 'report') {
          await Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => ReportScreen(actorId: actorId, targetType: targetType, targetId: targetId, conversationKind: conversationKind)));
        } else if (v == 'block') {
          await confirmBlock(context, actorId, targetType, targetId, ownerName, conversationKind: conversationKind);
        }
      },
      itemBuilder: (_) => [
        PopupMenuItem(key: const Key('sf-report'), value: 'report', child: Text(t.sfReport)),
        PopupMenuItem(key: const Key('sf-block'), value: 'block', child: Text(t.sfBlock)),
      ],
    );
  }
}

/// Ask, then block. Explains what a block does before it happens.
Future<bool> confirmBlock(BuildContext context, String actorId, String targetType, String targetId, String? name, {String? conversationKind}) async {
  final t = AppLocalizations.of(context);
  final state = AppScope.of(context);
  final messenger = ScaffoldMessenger.of(context);
  final ok = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(name == null || name.isEmpty ? t.sfBlockOther : t.sfBlockTitle(name)),
      content: Text(t.sfBlockBody),
      actions: [
        TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
        FilledButton(key: const Key('sf-block-ok'), onPressed: () => Navigator.of(ctx).pop(true), child: Text(t.sfBlock)),
      ],
    ),
  );
  if (ok != true) {
    return false;
  }
  try {
    await state.safety.blockTarget(actorId, targetType, targetId, conversationKind: conversationKind);
    messenger.showSnackBar(SnackBar(content: Text(t.sfBlocked)));
    return true;
  } catch (e) {
    if (context.mounted) {
      messenger.showSnackBar(SnackBar(content: Text(errorText(context, e))));
    }
    return false;
  }
}

/// Report form: reason (scam, fee request and unsafe are treated as urgent by staff) and optional details.
class ReportScreen extends StatefulWidget {
  const ReportScreen({super.key, required this.actorId, required this.targetType, required this.targetId, this.conversationKind});

  final String actorId;
  final String targetType;
  final String targetId;
  final String? conversationKind;

  @override
  State<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends State<ReportScreen> {
  final _key = IdempotencyKey();
  final _details = TextEditingController();
  String? _reason;
  bool _includeMessages = false;
  bool _busy = false;
  bool _sent = false;
  String? _error;

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final t = AppLocalizations.of(context);
    if (_reason == null) {
      setState(() => _error = t.sfChooseReason);
      return;
    }
    final state = AppScope.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final d = _details.text.trim();
      await state.safety.report(widget.actorId, widget.targetType, widget.targetId, _reason!, d.isEmpty ? null : d, _key,
          conversationKind: widget.conversationKind, includeMessages: _includeMessages);
      if (mounted) {
        setState(() => _sent = true);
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
    return Scaffold(
      appBar: AppBar(title: Text(t.sfReport)),
      body: ListView(
        key: const Key('sf-report-page'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_sent) ...[
            Text(t.sfThanks, key: const Key('sf-sent')),
            const SizedBox(height: 8),
            Text(t.sfSafetyTip),
          ] else ...[
            Text(t.sfIntro),
            Text(t.sfSafetyTip, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 4, children: [
              for (final r in SafetyRepository.reasons)
                ChoiceChip(key: Key('sf-r-$r'), label: Text(reportReasonName(t, r)), selected: _reason == r, onSelected: (_) => setState(() => _reason = r)),
            ]),
            if (widget.conversationKind != null)
              CheckboxListTile(
                key: const Key('sf-include'),
                value: _includeMessages,
                title: Text(t.sfIncludeMessages),
                onChanged: (v) => setState(() => _includeMessages = v == true),
              ),
            TextField(key: const Key('sf-details'), controller: _details, maxLength: 2000, maxLines: 4, decoration: InputDecoration(labelText: t.sfDetails)),
            if (_error != null) ErrorBanner(message: _error!),
            FilledButton(key: const Key('sf-send'), onPressed: _busy ? null : _send, child: Text(t.sfSend)),
          ],
        ],
      ),
    );
  }
}

/// Accounts this profile has blocked, with unblock.
class BlockedAccountsScreen extends StatefulWidget {
  const BlockedAccountsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<BlockedAccountsScreen> createState() => _BlockedAccountsScreenState();
}

class _BlockedAccountsScreenState extends State<BlockedAccountsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).safety.blocks(widget.actorId);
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

  Future<void> _unblock(String other) async {
    final state = AppScope.of(context);
    try {
      await state.safety.unblock(widget.actorId, other);
      await _load();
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
      appBar: AppBar(title: Text(t.sfBlockedAccounts)),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(t.sfBlockBody),
          if (_error != null) ErrorBanner(message: _error!),
          if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (list != null && list.isEmpty) Text(t.sfNoBlocks, key: const Key('sf-no-blocks')),
          for (final b in list ?? const <Map<String, dynamic>>[])
            ListTile(
              key: Key('sf-b-${b['actor_id']}'),
              leading: const Icon(Icons.block),
              title: Text(b['name'] as String? ?? ''),
              trailing: TextButton(key: Key('sf-unblock-${b['actor_id']}'), onPressed: () => _unblock(b['actor_id'] as String), child: Text(t.sfUnblock)),
            ),
        ],
      ),
    );
  }
}
