import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Reviews a provider received (IW-041): reply once to each; hidden ones show why.
class MyReviewsScreen extends StatefulWidget {
  const MyReviewsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyReviewsScreen> createState() => _MyReviewsScreenState();
}

class _MyReviewsScreenState extends State<MyReviewsScreen> {
  Map<String, dynamic>? _res;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final res = await AppScope.of(context).notifications.received(widget.actorId);
      if (mounted) {
        setState(() {
          _res = res;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _reply(String reviewId) async {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).notifications;
    var replyText = ''; // no controller: see request_detail_screen.dart
    final text = await showDialog<String>(
      context: context,
      builder: (d) => AlertDialog(
        title: Text(t.replyToReview),
        content: TextField(key: const Key('reply-text'), onChanged: (v) => replyText = v, maxLength: 1000, maxLines: 3),
        actions: [
          TextButton(onPressed: () => Navigator.of(d).pop(), child: Text(t.cancel)),
          FilledButton(key: const Key('reply-send'), onPressed: () => Navigator.of(d).pop(replyText.trim()), child: Text(t.send)),
        ],
      ),
    );
    if (text == null || text.length < 2 || !mounted) {
      return;
    }
    try {
      await repo.reply(widget.actorId, reviewId, text);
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
    final res = _res;
    final list = (res?['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final summary = (res?['summary'] as Map<String, dynamic>?) ?? const {};
    return Scaffold(
      appBar: AppBar(title: Text(t.myReviews)),
      body: res == null && _error == null
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              key: const Key('my-reviews'),
              padding: const EdgeInsets.all(16),
              children: [
                if (_error != null) ErrorBanner(message: _error!),
                if ((summary['count'] as int? ?? 0) > 0) Text('★ ${summary['average']} · ${t.reviewsCount(summary['count'] as int)}', style: Theme.of(context).textTheme.titleLarge),
                if (list.isEmpty) Text(t.noReviewsYet),
                for (final r in list)
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text('${'★' * (r['rating'] as int? ?? 0)}${'☆' * (5 - (r['rating'] as int? ?? 0))}'),
                        if ((r['body'] as String?)?.isNotEmpty == true) Text(r['body'] as String),
                        if (r['hidden_reason'] != null) Text(t.reviewHidden(r['hidden_reason'] as String), style: TextStyle(color: Theme.of(context).colorScheme.error)),
                        if (r['reply'] != null)
                          Text('${t.yourReply}: ${r['reply']}', style: Theme.of(context).textTheme.bodySmall)
                        else
                          TextButton(key: Key('reply-${r['id']}'), onPressed: () => _reply(r['id'] as String), child: Text(t.replyToReview)),
                      ]),
                    ),
                  ),
              ],
            ),
    );
  }
}
