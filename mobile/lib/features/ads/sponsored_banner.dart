import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/illustrations.dart';

/// Live adverts for one placement (IW-071m, FR-ADS-05). Every card says "Sponsored"; sponsored never means
/// verified. Hidden when advertising is switched off for this mode, when there is nothing to show, or on any
/// error — an advert must never block the home screen.
class SponsoredBanner extends StatefulWidget {
  const SponsoredBanner({super.key, required this.placement, required this.mode});

  final String placement;
  final String mode;

  @override
  State<SponsoredBanner> createState() => _SponsoredBannerState();
}

class _SponsoredBannerState extends State<SponsoredBanner> with AutomaticKeepAliveClientMixin {
  // Kept alive while scrolled away (IW-110b): no reload, no second impression count and no sudden jump of the
  // list when it would come back into view.
  @override
  bool get wantKeepAlive => true;

  List<Map<String, dynamic>> _ads = const [];
  final Map<String, Uint8List> _images = {};
  String? _loadedFor;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final on = state.config.moduleOn('advertising', widget.mode, fallback: false);
    final key = '$on|$locale';
    if (key != _loadedFor) {
      _loadedFor = key;
      _ads = const [];
      if (on) {
        _load(locale);
      }
    }
  }

  Future<void> _load(String locale) async {
    final repo = AppScope.of(context).ads;
    try {
      final ads = await repo.serve(widget.placement, locale: locale);
      final images = <String, Uint8List>{};
      for (final ad in ads) {
        final id = ad['campaign_id'] as String;
        try {
          images[id] = await repo.creative(id);
        } catch (_) {
          // An advert without its image is not shown.
        }
      }
      if (!mounted) {
        return;
      }
      final shown = ads.where((a) => images.containsKey(a['campaign_id']) && a['sponsored'] == true).toList();
      setState(() {
        _ads = shown;
        _images
          ..clear()
          ..addAll(images);
      });
      for (final ad in shown) {
        repo.record(ad['campaign_id'] as String, 'impression');
      }
    } catch (_) {
      if (mounted) {
        setState(() => _ads = const []);
      }
    }
  }

  Future<void> _tap(Map<String, dynamic> ad) async {
    final state = AppScope.of(context);
    final url = ad['link_url'] as String?;
    state.ads.record(ad['campaign_id'] as String, 'click');
    if (url != null && url.isNotEmpty) {
      await state.links.open(url);
    }
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    if (_ads.isEmpty) {
      return const SizedBox.shrink();
    }
    final t = AppLocalizations.of(context);
    return Column(
      key: Key('sponsored-${widget.placement}'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final ad in _ads)
          Card(
            clipBehavior: Clip.antiAlias,
            margin: const EdgeInsets.only(top: 12),
            child: InkWell(
              key: Key('ad-${ad['campaign_id']}'),
              onTap: () => _tap(ad),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Semantics(
                    label: ad['headline'] as String? ?? '',
                    image: true,
                    child: AspectRatio(
                      aspectRatio: ((ad['width'] as num?) ?? 3) / ((ad['height'] as num?) ?? 1),
                      child: Image.memory(_images[ad['campaign_id']]!, fit: BoxFit.cover, gaplessPlayback: true),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        SponsoredChip(t.sponsored, key: const Key('sponsored-label')),
                        const SizedBox(height: 4),
                        Text(ad['headline'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                        if ((ad['body'] as String? ?? '').isNotEmpty) Text(ad['body'] as String),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}
