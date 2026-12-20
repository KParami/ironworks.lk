import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Header button + sheet to switch profile and Customer / Service Provider mode (ADR-017).
/// No new sign-in: only the selected profile changes. The server still checks every request.
class ModeSwitchButton extends StatelessWidget {
  const ModeSwitchButton({super.key});

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    return TextButton.icon(
      key: const Key('mode-switch'),
      icon: const Icon(Icons.swap_horiz),
      // Short and capped so the IRONWORKS.LK name in the header is never cut off (IW-140); provider mode uses the
      // short word "Business" so it is not cut to "Service provi…" (IW-141). The sheet keeps the full names.
      label: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 110),
        child: Text(state.providerMode ? t.modeProviderShort : t.modeCustomer, maxLines: 1, overflow: TextOverflow.ellipsis),
      ),
      onPressed: () => showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (_) => const ModeSwitchSheet(),
      ),
    );
  }
}

class ModeSwitchSheet extends StatelessWidget {
  const ModeSwitchSheet({super.key});

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    return SafeArea(
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        children: [
          Text(t.switchModeTitle, style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 4),
          Text(t.switchModeHelp),
          const SizedBox(height: 12),
          for (final actor in state.actors) _ActorModes(actor: actor),
        ],
      ),
    );
  }
}

class _ActorModes extends StatefulWidget {
  const _ActorModes({required this.actor});

  final Map<String, dynamic> actor;

  @override
  State<_ActorModes> createState() => _ActorModesState();
}

class _ActorModesState extends State<_ActorModes> {
  bool _busy = false;
  final IdempotencyKey _key = IdempotencyKey();

  Future<void> _choose(String mode) async {
    final state = AppScope.of(context);
    await state.switchTo(widget.actor['id'] as String, mode);
    if (mounted) {
      Navigator.of(context).pop();
    }
  }

  Future<void> _becomeProvider() async {
    final state = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _busy = true);
    try {
      await state.business.activateRole(widget.actor['id'] as String, 'SERVICE_PROVIDER', _key);
      await state.refreshMe();
      await state.switchTo(widget.actor['id'] as String, 'provider');
      if (mounted) {
        Navigator.of(context).pop();
      }
    } catch (e) {
      if (mounted) {
        messenger.showSnackBar(SnackBar(content: Text(errorText(context, e))));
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
    final state = AppScope.of(context);
    final id = widget.actor['id'] as String;
    final modes = AppState.modesOf(widget.actor);
    final isBusiness = widget.actor['type'] == 'organization';
    final name = (widget.actor['display_name'] as String?) ?? (isBusiness ? t.businessProfile : t.personalProfile);
    final selected = state.selectedActorId == id;
    final providerStatus = widget.actor['provider_status'] as String? ?? 'none';

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(children: [
              Icon(isBusiness ? Icons.store_mall_directory_outlined : Icons.person_outline),
              const SizedBox(width: 8),
              Expanded(child: Text(name, style: Theme.of(context).textTheme.titleMedium)),
            ]),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              if (modes.contains('customer'))
                ChoiceChip(
                  key: Key('mode-customer-$id'),
                  label: Text(t.modeCustomer),
                  selected: selected && !state.providerMode,
                  onSelected: (_) => _choose('customer'),
                ),
              if (modes.contains('provider'))
                ChoiceChip(
                  key: Key('mode-provider-$id'),
                  label: Text(t.modeProvider),
                  selected: selected && state.providerMode,
                  onSelected: (_) => _choose('provider'),
                ),
              if (!modes.contains('provider') && providerStatus == 'none')
                OutlinedButton.icon(
                  key: Key('mode-become-provider-$id'),
                  icon: const Icon(Icons.handyman_outlined),
                  label: Text(t.becomeProvider),
                  onPressed: _busy ? null : _becomeProvider,
                ),
              if (providerStatus == 'suspended') Text(t.providerSuspendedTitle),
            ]),
          ],
        ),
      ),
    );
  }
}
