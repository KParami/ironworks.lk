import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../core/phone.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/labels.dart';
import '../../ui/messages.dart';

/// Members of one business: list (masked phones), invite by number, remove / leave (FR-ID-04).
/// The server decides who may do what; buttons the person cannot use return a clear error.
class MembersScreen extends StatefulWidget {
  const MembersScreen({super.key, required this.organizationId, required this.businessName});

  final String organizationId;
  final String businessName;

  @override
  State<MembersScreen> createState() => _MembersScreenState();
}

class _MembersScreenState extends State<MembersScreen> {
  List<Map<String, dynamic>>? _members;
  String? _error;
  String? _notice;
  bool _busy = false;
  final _phone = TextEditingController();
  String _role = 'quotation_staff';
  IdempotencyKey _inviteKey = IdempotencyKey();

  @override
  void initState() {
    super.initState();
    // AppScope can only be read after the first frame.
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).business;
    try {
      final list = await repo.members(widget.organizationId);
      if (mounted) {
        setState(() {
          _members = list;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _invite() async {
    final t = AppLocalizations.of(context);
    final phone = PhoneNumbers.normalize(_phone.text);
    if (phone == null) {
      setState(() => _error = t.phoneInvalid);
      return;
    }
    final repo = AppScope.of(context).business;
    setState(() {
      _busy = true;
      _error = null;
      _notice = null;
    });
    try {
      await repo.invite(widget.organizationId, phone, _role, _inviteKey);
      _inviteKey = IdempotencyKey();
      _phone.clear();
      if (mounted) {
        setState(() => _notice = t.inviteSent);
      }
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

  Future<void> _remove(Map<String, dynamic> member) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        content: Text(t.confirmRemove),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(t.cancel)),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(t.remove)),
        ],
      ),
    );
    if (ok != true) {
      return;
    }
    try {
      await state.business.removeMembership(member['id'] as String);
      if (member['is_me'] == true) {
        await state.refreshMe();
        if (mounted) {
          Navigator.of(context).pop();
        }
        return;
      }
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
    final members = _members;
    return Scaffold(
      appBar: AppBar(title: Text(widget.businessName)),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (_error != null) ...[ErrorBanner(message: _error!), const SizedBox(height: 12)],
              if (_notice != null) ...[
                Card(child: Padding(padding: const EdgeInsets.all(12), child: Text(_notice!))),
                const SizedBox(height: 12),
              ],
              Text(t.members, style: Theme.of(context).textTheme.titleMedium),
              if (members == null && _error == null) const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator())),
              for (final m in members ?? const <Map<String, dynamic>>[])
                ListTile(
                  leading: const Icon(Icons.person_outline),
                  title: Text((m['display_name'] as String?) ?? (m['phone_masked'] as String? ?? '')),
                  subtitle: Text([
                    orgRoleName(t, m['org_role'] as String? ?? ''),
                    if (m['status'] == 'invited') t.invitedStatus,
                    if (m['display_name'] != null) m['phone_masked'] as String? ?? '',
                  ].join(' · ')),
                  trailing: IconButton(
                    tooltip: m['is_me'] == true ? t.leaveBusiness : t.remove,
                    icon: Icon(m['is_me'] == true ? Icons.logout : Icons.person_remove_outlined),
                    onPressed: () => _remove(m),
                  ),
                ),
              const Divider(height: 32),
              Text(t.inviteMember, style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 4),
              Text(t.inviteHelp),
              const SizedBox(height: 12),
              TextField(
                key: const Key('invite-phone'),
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(labelText: t.phoneLabel, hintText: t.phoneHint),
                onChanged: (_) => _inviteKey = IdempotencyKey(),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: _role,
                items: [for (final r in invitableOrgRoles) DropdownMenuItem(value: r, child: Text(orgRoleName(t, r)))],
                onChanged: (v) => setState(() {
                  _role = v ?? _role;
                  _inviteKey = IdempotencyKey();
                }),
              ),
              const SizedBox(height: 12),
              FilledButton(
                key: const Key('send-invite'),
                onPressed: _busy ? null : _invite,
                child: Text(t.invite),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
