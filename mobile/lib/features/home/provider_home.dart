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
import 'home_sections_view.dart';
import '../materials/material_rfq_screens.dart';

/// Service Provider Mode home dashboard (ADR-017). Shows verification state first;
/// work areas are placeholders until their API tickets exist (IW-030/032/037/039). Verification opens IW-017m.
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

    return ListView(
      key: const Key('provider-home'),
      padding: const EdgeInsets.all(16),
      children: [
        Text(t.providerDashboard, style: Theme.of(context).textTheme.headlineSmall),
        Text(name, style: Theme.of(context).textTheme.titleMedium),
        const SizedBox(height: 12),
        if (status == 'pending_verification')
          Card(
            key: const Key('provider-pending'),
            color: scheme.secondaryContainer,
            child: ListTile(
              leading: const Icon(Icons.verified_user_outlined),
              title: Text(t.providerPendingTitle),
              subtitle: Text(t.providerPendingBody),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => onAction('verification'),
            ),
          ),
        if (status == 'active')
          Card(
            key: const Key('provider-active'),
            child: ListTile(leading: const Icon(Icons.verified), title: Text(t.providerActiveTitle)),
          ),
        // Sections published from the admin console for Provider Mode (IW-027).
        HomeSectionsView(sections: state.config.homeProvider, onAction: onAction),
        const SponsoredBanner(placement: 'home_banner_app', mode: 'provider'),
        _Area(icon: Icons.work_outline, title: t.providerLeads),
        _Area(icon: Icons.request_quote_outlined, title: t.providerQuotes),
        _Area(icon: Icons.engineering_outlined, title: t.providerProjects),
        _Area(icon: Icons.map_outlined, title: t.providerAvailability),
        Card(
          child: ListTile(
            key: const Key('provider-billing'),
            leading: const Icon(Icons.receipt_long_outlined),
            title: Text(t.billingTitle),
            trailing: const Icon(Icons.chevron_right),
            onTap: () {
              final id = actor['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => BillingScreen(actorId: id)));
              }
            },
          ),
        ),
        if (state.config.moduleOn('advertising', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-advertise'),
              leading: const Icon(Icons.campaign_outlined),
              title: Text(t.advertiseLink),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyAdsScreen(actorId: id)));
                }
              },
            ),
          ),
        Card(
          child: ListTile(
            key: const Key('provider-requests'),
            leading: const Icon(Icons.inbox_outlined),
            title: Text(t.requestsForYou),
            trailing: const Icon(Icons.chevron_right),
            onTap: () {
              final id = actor['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RequestFeedScreen(actorId: id)));
              }
            },
          ),
        ),
        Card(
          child: ListTile(
            key: const Key('provider-quotes'),
            leading: const Icon(Icons.request_quote_outlined),
            title: Text(t.myQuotes),
            trailing: const Icon(Icons.chevron_right),
            onTap: () {
              final id = actor['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RequestFeedScreen(actorId: id, quotesOnly: true)));
              }
            },
          ),
        ),
        Card(
          child: ListTile(
            key: const Key('provider-reviews'),
            leading: const Icon(Icons.star_outline),
            title: Text(t.myReviews),
            trailing: const Icon(Icons.chevron_right),
            onTap: () {
              final id = actor['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyReviewsScreen(actorId: id)));
              }
            },
          ),
        ),
        Card(
          child: ListTile(
            key: const Key('provider-public-profile'),
            leading: const Icon(Icons.storefront_outlined),
            title: Text(t.myPublicProfile),
            subtitle: Text(t.myPublicProfileHint),
            trailing: const Icon(Icons.chevron_right),
            onTap: () {
              final id = actor['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyProviderProfileScreen(actorId: id)));
              }
            },
          ),
        ),
        if (state.config.moduleOn('materials', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-materials'),
              leading: const Icon(Icons.inventory_2_outlined),
              title: Text(t.myMaterialProducts),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyMaterialProductsScreen(actorId: id)));
                }
              },
            ),
          ),
        if (state.config.moduleOn('materials', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-material-rfqs'),
              leading: const Icon(Icons.request_quote_outlined),
              title: Text(t.rfqFeed),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RfqFeedScreen(actorId: id)));
                }
              },
            ),
          ),
        if (state.config.moduleOn('property', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-property'),
              leading: const Icon(Icons.warehouse_outlined),
              title: Text(t.prMyListings),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyPropertyListingsScreen(actorId: id)));
                }
              },
            ),
          ),
        if (state.config.moduleOn('employment', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-jobs'),
              leading: const Icon(Icons.work_outline),
              title: Text(t.jbMyVacancies),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyVacanciesScreen(actorId: id)));
                }
              },
            ),
          ),
        if (state.config.moduleOn('labour', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-labour'),
              leading: const Icon(Icons.groups_outlined),
              title: Text(t.labSupply),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourFeedScreen(actorId: id)));
                }
              },
            ),
          ),
        if (state.config.moduleOn('rentals', 'provider', fallback: false))
          Card(
            child: ListTile(
              key: const Key('provider-rentals'),
              leading: const Icon(Icons.construction),
              title: Text(t.myRentalItems),
              trailing: const Icon(Icons.chevron_right),
              onTap: () {
                final id = actor['id'] as String?;
                if (id != null) {
                  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyRentalItemsScreen(actorId: id)));
                }
              },
            ),
          ),
        Card(
          child: ListTile(
            key: const Key('provider-faq'),
            leading: const Icon(Icons.help_outline),
            title: Text(t.helpTitle),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const HelpScreen(audience: 'provider'))),
          ),
        ),
        Card(
          child: ListTile(
            key: const Key('provider-help'),
            leading: const Icon(Icons.support_agent),
            title: Text(t.helpSupport),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => onAction('support'),
          ),
        ),
        Card(
          child: ListTile(
            key: const Key('provider-verification'),
            leading: const Icon(Icons.badge_outlined),
            title: Text(t.providerVerification),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => onAction('verification'),
          ),
        ),
      ],
    );
  }
}

class _Area extends StatelessWidget {
  const _Area({required this.icon, required this.title});

  final IconData icon;
  final String title;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: ListTile(
        leading: Icon(icon),
        title: Text(title),
        subtitle: Text(AppLocalizations.of(context).comingSoon),
      ),
    );
  }
}
