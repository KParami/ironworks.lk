import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/illustrations.dart';

/// Live adverts for one placement (IW-071m, FR-ADS-05). Every card says "Sponsored"; sponsored never means
/// verified. Hidden when advertising is switched off for this mode, when there is nothing to show, or on any
/// error — an advert must never block the home screen.
class SponsoredBanner extends StatefulWidget {
  const SponsoredBanner({super.key, required this.placement, required this.mode, this.onAdvertise});

  final String placement;
  final String mode;

  /// Where the "Your advert here" notice leads (provider mode: My adverts). Null: the notice only informs.
  final VoidCallback? onAdvertise;

  @override
  State<SponsoredBanner> createState() => _SponsoredBannerState();
}

class _SponsoredBannerState extends State<SponsoredBanner> with AutomaticKeepAliveClientMixin {
  // Kept alive while scrolled away (IW-110b): no reload, no second impression count and no sudden jump of the
  // list when it would come back into view.
  @override
  bool get wantKeepAlive => true;

  List<Map<String, dynamic>> _ads = const [];
  bool _on = false;
  final Map<String, Uint8List> _images = {};
  String? _loadedFor;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final on = state.config.moduleOn('advertising', widget.mode, fallback: false);
    _on = on;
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

  final PageController _pages = PageController();
  int _page = 0;

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final t = AppLocalizations.of(context);
    if (_ads.isEmpty) {
      // Advertising on but no approved, paid advert yet: our own "Your advert here" notice keeps the place visible
      // (IW-142, like the website). It is not an advert, so it never carries the "Sponsored" label.
      return _on ? _house(context, t) : const SizedBox.shrink();
    }
    final scheme = Theme.of(context).colorScheme;
    // Photo banner carousel (IW-110f): swipe between adverts; the dots show where you are. No auto-scroll.
    return Column(
      key: Key('sponsored-${widget.placement}'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: 12),
        LayoutBuilder(
          builder: (context, box) => SizedBox(
            height: (box.maxWidth / 1.9).clamp(150.0, 260.0),
            child: PageView.builder(
              controller: _pages,
              itemCount: _ads.length,
              onPageChanged: (i) => setState(() => _page = i),
              itemBuilder: (context, i) => _card(context, t, _ads[i]),
            ),
          ),
        ),
        if (_ads.length > 1)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                for (var i = 0; i < _ads.length; i++)
                  AnimatedContainer(
                    duration: const Duration(milliseconds: 200),
                    margin: const EdgeInsets.symmetric(horizontal: 3),
                    width: i == _page ? 22 : 7,
                    height: 7,
                    decoration: BoxDecoration(color: i == _page ? scheme.secondary : scheme.outlineVariant, borderRadius: BorderRadius.circular(4)),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  Widget _card(BuildContext context, AppLocalizations t, Map<String, dynamic> ad) {
    final body = ad['body'] as String? ?? '';
    final link = (ad['link_url'] as String? ?? '').isNotEmpty;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 2),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(22),
        child: Material(
          color: const Color(0xFF111111),
          child: InkWell(
            key: Key('ad-${ad['campaign_id']}'),
            onTap: () => _tap(ad),
            child: Stack(
              fit: StackFit.expand,
              children: [
                Semantics(
                  label: ad['headline'] as String? ?? '',
                  image: true,
                  child: Image.memory(_images[ad['campaign_id']]!, fit: BoxFit.cover, gaplessPlayback: true),
                ),
                const DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(colors: [Color(0xEE0B0B0C), Color(0x990B0B0C), Color(0x000B0B0C)], stops: [0, 0.5, 0.85]),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(18, 16, 90, 16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      SponsoredChip(t.sponsored, key: const Key('sponsored-label')),
                      const SizedBox(height: 8),
                      Text(ad['headline'] as String? ?? '', maxLines: 2, overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: Colors.white, fontSize: 21, fontWeight: FontWeight.w800, height: 1.15, letterSpacing: -0.3)),
                      if (body.isNotEmpty) ...[
                        const SizedBox(height: 4),
                        Text(body, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xCCFFFFFF), fontSize: 13)),
                      ],
                      if (link) ...[
                        const SizedBox(height: 10),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                          decoration: BoxDecoration(color: const Color(0xFFC2410C), borderRadius: BorderRadius.circular(12)),
                          child: Row(mainAxisSize: MainAxisSize.min, children: [
                            Text(t.adView, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
                            const SizedBox(width: 6),
                            const Icon(Icons.arrow_forward, color: Colors.white, size: 16),
                          ]),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _house(BuildContext context, AppLocalizations t) {
    return Padding(
      key: const Key('ad-house'),
      padding: const EdgeInsets.only(top: 12),
      child: AspectRatio(
        aspectRatio: 1.9,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(22),
          child: Material(
            color: const Color(0xFF111111),
            child: InkWell(
              onTap: widget.onAdvertise,
              child: Stack(fit: StackFit.expand, children: [
                ExcludeSemantics(
                  child: Image.asset('assets/photos/welding.jpg', fit: BoxFit.cover, errorBuilder: (context, error, stack) => const SizedBox.shrink()),
                ),
                const DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(colors: [Color(0xF20B0B0C), Color(0xB30B0B0C), Color(0x330B0B0C)], stops: [0, 0.55, 1]),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(18, 16, 60, 16),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.center, children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(border: Border.all(color: const Color(0x99FFFFFF)), borderRadius: BorderRadius.circular(8)),
                      child: const Text('IRONWORKS.LK', style: TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w800, letterSpacing: 0.6)),
                    ),
                    const SizedBox(height: 8),
                    Text(t.houseAdTitle, maxLines: 2, overflow: TextOverflow.ellipsis,
                        style: const TextStyle(color: Colors.white, fontSize: 21, fontWeight: FontWeight.w800, height: 1.15, letterSpacing: -0.3)),
                    const SizedBox(height: 4),
                    Text(t.houseAdBody, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xCCFFFFFF), fontSize: 13)),
                    if (widget.onAdvertise != null) ...[
                      const SizedBox(height: 10),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                        decoration: BoxDecoration(color: const Color(0xFFC2410C), borderRadius: BorderRadius.circular(12)),
                        child: Row(mainAxisSize: MainAxisSize.min, children: [
                          Text(t.houseAdAction, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
                          const SizedBox(width: 6),
                          const Icon(Icons.arrow_forward, color: Colors.white, size: 16),
                        ]),
                      ),
                    ],
                  ]),
                ),
              ]),
            ),
          ),
        ),
      ),
    );
  }
}
