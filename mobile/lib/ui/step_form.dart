import 'package:material_ui/material_ui.dart';

import '../l10n/app_localizations.dart';

/// One step of a [StepForm]: a short title, an icon and its fields.
class FormStep {
  const FormStep({required this.title, required this.icon, required this.children});

  final String title;
  final IconData icon;
  final List<Widget> children;
}

/// A long form split into short steps (IW-153, like the website's "Request workers" wizard): a progress bar,
/// "Step 2 of 3", one step's fields at a time, Back and Next, and the send button on the last step. Next checks only
/// the fields of the step on screen; the send button checks every step again before [onSubmit].
class StepForm extends StatefulWidget {
  const StepForm({
    super.key,
    required this.steps,
    required this.submitLabel,
    required this.onSubmit,
    this.busy = false,
    this.header,
    this.submitKey = const Key('step-submit'),
  });

  final List<FormStep> steps;
  final String submitLabel;
  final Future<void> Function() onSubmit;
  final bool busy;

  /// Shown above every step (errors, the service name…).
  final Widget? header;
  final Key submitKey;

  @override
  State<StepForm> createState() => _StepFormState();
}

class _StepFormState extends State<StepForm> {
  late final List<GlobalKey<FormState>> _forms = [for (final _ in widget.steps) GlobalKey<FormState>()];
  int _at = 0;

  bool _check(int i) => _forms[i].currentState?.validate() ?? true;

  void _next() {
    if (_check(_at)) {
      setState(() => _at++);
    }
  }

  Future<void> _send() async {
    if (_check(_at)) {
      await widget.onSubmit();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final theme = Theme.of(context);
    final step = widget.steps[_at];
    final last = _at == widget.steps.length - 1;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: LinearProgressIndicator(key: const Key('step-progress'), value: (_at + 1) / widget.steps.length, minHeight: 6),
          ),
          const SizedBox(height: 10),
          Row(children: [
            Icon(step.icon, color: theme.colorScheme.primary),
            const SizedBox(width: 8),
            Expanded(child: Text(step.title, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800))),
            Text(t.stepOf(_at + 1, widget.steps.length), key: const Key('step-count'),
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
          ]),
        ]),
      ),
      Expanded(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
          // Only the step on screen is built; each step keeps its own form state while the others wait.
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            ?widget.header,
            for (var i = 0; i < widget.steps.length; i++)
              Offstage(
                offstage: i != _at,
                child: Form(key: _forms[i], child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: widget.steps[i].children)),
              ),
          ]),
        ),
      ),
      SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: Row(children: [
            if (_at > 0) ...[
              Expanded(child: OutlinedButton(key: const Key('step-back'), onPressed: widget.busy ? null : () => setState(() => _at--), child: Text(t.stepBack))),
              const SizedBox(width: 12),
            ],
            Expanded(
              flex: 2,
              child: last
                  ? FilledButton(key: widget.submitKey, onPressed: widget.busy ? null : _send, child: Text(widget.submitLabel))
                  : FilledButton(key: const Key('step-next'), onPressed: _next, child: Text(t.stepNext)),
            ),
          ]),
        ),
      ),
    ]);
  }
}
