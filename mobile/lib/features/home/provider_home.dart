import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../content/help_screen.dart';
import '../labour/labour_feed_screen.dart';
import '../materials/my_material_products_screen.dart';
import '../employment/my_vacancies_screen.dart';
import '../property/my_property_listings_screen.dart';
import '../rentals/my_rental_items_screen.dart';
import '../ads/my_ads_screen.dart';
import '../ads/sponsored_banner.dart';
import '../billing/billing_screen.dart';
import '../providers/my_provider_profile_screen.dart';
import '../requests/request_feed_screen.dart';
import '../reviews/my_reviews_screen.dart';
import '../../ui/brand.dart';
import '../../ui/illustrations.dart';
import '../../ui/menu.dart';
import 'home_sections_view.dart';
import '../materials/material_rfq_screens.dart';

/// Service Provider Mode home dashboard (ADR-017; redesigned IW-110b). Shows verification state first, then the
/// daily work as illustrated tiles and the selling/business menus. Verification opens IW-017m.
class ProviderHome extends StatelessWidget {
  const ProviderHome({super.key, required this.onAction});

  final void Function(String action) onAction;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final actor = state.currentActor ?? const <String, dynamic>{};
    final status = actor['provider_status'] as String? ?? 'none';
    final isBusiness = actor['type'] == 'organization';
    final name = (actor['display_name'] as String?) ?? (isBusiness ? t.businessProfile : t.personalProfile);
    final scheme = Theme.of(context).colorScheme;

    bool on(String module) => state.config.moduleOn(module, 'provider', fallback: false);
    void open(Widget Function(String actorId) page) {
      final id = actor['id'] as String?;
      if (id != null) {
        Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page(id)));
      }
    }

    // Roles this profile holds (display only; the server checks every call). A profile with no specific role yet
    // sees the service-provider set, which is how most providers start.
    final roles = <String>{
      for (final r in (actor['roles'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>())
        if (r['status'] == 'active' || r['status'] == 'pending_verification') r['role'] as String? ?? '',
    };
    final sellerRoles = {'SERVICE_PROVIDER', 'MATERIAL_SUPPLIER', 'TOOL_RENTAL_PROVIDER', 'LABOUR_PROVIDER', 'PROPERTY_PROVIDER', 'EMPLOYER'};
    final services = roles.contains('SERVICE_PROVIDER') || roles.intersection(sellerRoles).isEmpty;
    bool has(String role, String module) => roles.contains(role) && on(module);

    // Each role's daily work as big illustrated tiles, as on the role boards (IW-110d). Whatever is a tile here is
    // not repeated in the menu below.
    final work = <Widget>[
      if (services) ...[
        CategoryTile(key: const Key('provider-requests'), art: 'jobs', label: t.requestsForYou, onTap: () => open((id) => RequestFeedScreen(actorId: id))),
        CategoryTile(
          key: const Key('provider-quotes'),
          art: 'quotes',
          label: t.myQuotes,
          onTap: () => open((id) => RequestFeedScreen(actorId: id, quotesOnly: true)),
        ),
      ],
      if (has('MATERIAL_SUPPLIER', 'materials')) ...[
        CategoryTile(key: const Key('provider-materials'), art: 'hardware', label: t.myMaterialProducts, onTap: () => open((id) => MyMaterialProductsScreen(actorId: id))),
        CategoryTile(key: const Key('provider-material-rfqs'), art: 'quotes', label: t.rfqFeed, onTap: () => open((id) => RfqFeedScreen(actorId: id))),
      ],
      if (has('TOOL_RENTAL_PROVIDER', 'rentals'))
        CategoryTile(key: const Key('provider-rentals'), art: 'rental', label: t.myRentalItems, onTap: () => open((id) => MyRentalItemsScreen(actorId: id))),
      if (has('LABOUR_PROVIDER', 'labour'))
        CategoryTile(key: const Key('provider-labour'), art: 'labour', label: t.labSupply, onTap: () => open((id) => LabourFeedScreen(actorId: id))),
      if (has('PROPERTY_PROVIDER', 'property'))
        CategoryTile(key: const Key('provider-property'), art: 'property', label: t.prMyListings, onTap: () => open((id) => MyPropertyListingsScreen(actorId: id))),
      if (has('EMPLOYER', 'employment'))
        CategoryTile(key: const Key('provider-jobs'), art: 'jobs', label: t.jbMyVacancies, onTap: () => open((id) => MyVacanciesScreen(actorId: id))),
      CategoryTile(key: const Key('provider-public-profile'), art: 'providers', label: t.myPublicProfile, onTap: () => open((id) => MyProviderProfileScreen(actorId: id))),
      CategoryTile(key: const Key('provider-reviews'), art: 'services', label: t.myReviews, onTap: () => open((id) => MyReviewsScreen(actorId: id))),
    ];

    final sell = <Widget>[
      if (on('materials') && !has('MATERIAL_SUPPLIER', 'materials')) ...[
        MenuTile(key: const Key('provider-materials'), icon: Icons.inventory_2_outlined, title: t.myMaterialProducts, onTap: () => open((id) => MyMaterialProductsScreen(actorId: id))),
        MenuTile(key: const Key('provider-material-rfqs'), icon: Icons.request_quote_outlined, title: t.rfqFeed, onTap: () => open((id) => RfqFeedScreen(actorId: id))),
      ],
      if (on('rentals') && !has('TOOL_RENTAL_PROVIDER', 'rentals'))
        MenuTile(key: const Key('provider-rentals'), icon: Icons.construction, title: t.myRentalItems, onTap: () => open((id) => MyRentalItemsScreen(actorId: id))),
      if (on('labour') && !has('LABOUR_PROVIDER', 'labour'))
        MenuTile(key: const Key('provider-labour'), icon: Icons.groups_outlined, title: t.labSupply, onTap: () => open((id) => LabourFeedScreen(actorId: id))),
      if (on('property') && !has('PROPERTY_PROVIDER', 'property'))
        MenuTile(key: const Key('provider-property'), icon: Icons.warehouse_outlined, title: t.prMyListings, onTap: () => open((id) => MyPropertyListingsScreen(actorId: id))),
      if (on('employment') && !has('EMPLOYER', 'employment'))
        MenuTile(key: const Key('provider-jobs'), icon: Icons.work_outline, title: t.jbMyVacancies, onTap: () => open((id) => MyVacanciesScreen(actorId: id))),
      if (!services) ...[
        MenuTile(key: const Key('provider-requests'), icon: Icons.inbox_outlined, title: t.requestsForYou, onTap: () => open((id) => RequestFeedScreen(actorId: id))),
        MenuTile(
          key: const Key('provider-quotes'),
          icon: Icons.request_quote_outlined,
          title: t.myQuotes,
          onTap: () => open((id) => RequestFeedScreen(actorId: id, quotesOnly: true)),
        ),
      ],
    ];

    final business = <Widget>[
      MenuTile(key: const Key('provider-billing'), icon: Icons.receipt_long_outlined, title: t.billingTitle, onTap: () => open((id) => BillingScreen(actorId: id))),
      if (on('advertising'))
        MenuTile(key: const Key('provider-advertise'), icon: Icons.campaign_outlined, title: t.advertiseLink, onTap: () => open((id) => MyAdsScreen(actorId: id))),
      MenuTile(key: const Key('provider-verification'), icon: Icons.badge_outlined, title: t.providerVerification, onTap: () => onAction('verification')),
      MenuTile(
        key: const Key('provider-faq'),
        icon: Icons.help_outline,
        title: t.helpTitle,
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const HelpScreen(audience: 'provider'))),
      ),
      MenuTile(key: const Key('provider-help'), icon: Icons.support_agent, title: t.helpSupport, onTap: () => onAction('support')),
    ];

    Widget pad(Widget child) => Padding(padding: const EdgeInsets.symmetric(horizontal: 16), child: child);

    return ListView(
      key: const Key('provider-home'),
      padding: const EdgeInsets.only(bottom: 24),
      children: [
        // Navy header with the profile name and its state (design board "ProviderHome").
        Container(
          key: const Key('provider-hero'),
          margin: const EdgeInsets.fromLTRB(16, 12, 16, 4),
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            color: Brand.navy,
            borderRadius: BorderRadius.circular(22),
          ),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(t.providerDashboard, style: Theme.of(context).textTheme.titleLarge?.copyWith(color: Colors.white)),
                    const SizedBox(height: 4),
                    Text(name, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: const Color(0xFFC9CFDD))),
                  ],
                ),
              ),
              Illustration(_heroArt(roles), size: 56),
            ],
          ),
        ),
        if (status == 'pending_verification')
          pad(Card(
            key: const Key('provider-pending'),
            color: scheme.secondaryContainer,
            child: ListTile(
              leading: const Icon(Icons.verified_user_outlined),
              title: Text(t.providerPendingTitle),
              subtitle: Text(t.providerPendingBody),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => onAction('verification'),
            ),
          )),
        if (status == 'active')
          pad(Card(
            key: const Key('provider-active'),
            child: ListTile(leading: const Icon(Icons.verified, color: Brand.verified), title: Text(t.providerActiveTitle)),
          )),
        // Sections published from the admin console for Provider Mode (IW-027).
        pad(HomeSectionsView(sections: state.config.homeProvider, onAction: onAction)),
        pad(SponsoredBanner(placement: 'home_banner_app', mode: 'provider', onAdvertise: () => open((id) => MyAdsScreen(actorId: id)))),
        SectionTitle(t.homeProviderWork),
        pad(TileGrid(children: work)),
        pad(MenuGroup(title: t.homeProviderSell, children: sell)),
        pad(MenuGroup(title: t.homeProviderBusiness, children: business)),
      ],
    );
  }
}

/// Picture in the header for the profile's main role.
String _heroArt(Set<String> roles) {
  for (final pair in const [
    ('SERVICE_PROVIDER', 'services'),
    ('MATERIAL_SUPPLIER', 'hardware'),
    ('TOOL_RENTAL_PROVIDER', 'rental'),
    ('LABOUR_PROVIDER', 'labour'),
    ('PROPERTY_PROVIDER', 'property'),
    ('EMPLOYER', 'jobs'),
  ]) {
    if (roles.contains(pair.$1)) {
      return pair.$2;
    }
  }
  return 'services';
}

