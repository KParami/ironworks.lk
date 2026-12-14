import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// SMS and email notifications for this person (IW-106m): an email used only after its link is opened, and on/off
/// switches. Which kinds go by SMS or email is chosen by IRONWORKS.LK; texts are always short and generic.
class NotifyChannelsScreen extends StatefulWidget {
  const NotifyChannelsScreen({super.key});

  @override
  State<NotifyChannelsScreen> createState() => _NotifyChannelsScreenState();
}

class _NotifyChannelsScreenState extends State<NotifyChannelsScreen> {
  final _email = TextEditingController();
  bool _busy = false;
  String? _error;
  String? _notice;
  bool _loaded = false;

  static final _emailRe = RegExp(r'^[^@\s<>]+@[^@\s<>]+\.[^@\s<>]+$');

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded) {
      _loaded = true;
      _email.text = AppScope.of(context).me?['email'] as String? ?? '';
    }
  }

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _run(Future<void> Function() f, {String? done}) async {
    setState(() {
      _busy = true;
      _error = null;
      _notice = null;
    });
    try {
      await f();
      if (mounted) {
        await AppScope.of(context).refreshMe();
      }
      if (mounted && done != null) {
        setState(() => _notice = done);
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

  Future<void> _saveEmail() async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final v = _email.text.trim();
    if (v.isNotEmpty && (!_emailRe.hasMatch(v) || v.length > 190)) {
      setState(() => _error = t.ncEmailInvalid);
      return;
    }
    await _run(() => state.api.put('/me/email', body: {'email': v.isEmpty ? null : v}), done: v.isEmpty ? t.ncEmailRemoved : t.ncCheckInbox);
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final me = state.me ?? const <String, dynamic>{};
    final pending = me['email_pending'] as String?;
    final verified = me['email'] as String?;
    return Scaffold(
      appBar: AppBar(title: Text(t.ncTitle)),
      body: ListView(
        key: const Key('notify-channels'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) ErrorBanner(message: _error!),
          if (_notice != null) Card(key: const Key('nc-notice'), child: ListTile(leading: const Icon(Icons.check_circle_outline), title: Text(_notice!))),
          Text(t.ncHelp),
          SwitchListTile(
            key: const Key('nc-sms'),
            contentPadding: EdgeInsets.zero,
            title: Text(t.ncSms),
            value: me['notify_sms'] != false,
            onChanged: _busy ? null : (v) => _run(() => state.api.patch('/me/notification-channels', body: {'sms': v})),
          ),
          SwitchListTile(
            key: const Key('nc-email'),
            contentPadding: EdgeInsets.zero,
            title: Text(t.ncEmail),
            subtitle: verified == null ? Text(t.ncNoEmailYet) : null,
            value: me['notify_email'] != false,
            onChanged: _busy ? null : (v) => _run(() => state.api.patch('/me/notification-channels', body: {'email': v})),
          ),
          const Divider(height: 32),
          TextField(
            key: const Key('nc-email-field'),
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            maxLength: 190,
            decoration: InputDecoration(labelText: t.ncEmailLabel, helperText: t.ncEmailHelp, helperMaxLines: 3),
          ),
          if (verified != null) Text('✓ ${t.ncVerified}', key: const Key('nc-verified')),
          if (pending != null) Text(t.ncPending(pending), key: const Key('nc-pending')),
          const SizedBox(height: 8),
          FilledButton(key: const Key('nc-save-email'), onPressed: _busy ? null : _saveEmail, child: Text(t.ncSaveEmail)),
        ],
      ),
    );
  }
}
