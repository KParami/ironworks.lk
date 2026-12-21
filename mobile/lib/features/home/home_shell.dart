import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../core/remote_config.dart';
import '../../ui/brand.dart';
import '../../ui/illustrations.dart';
import '../../ui/labels.dart';
import '../../ui/menu.dart';
import '../../ui/messages.dart';
import '../ads/my_ads_screen.dart';
import '../ads/sponsored_banner.dart';
import '../billing/billing_screen.dart';
import '../catalog/services_screen.dart';
import '../content/help_screen.dart';
import '../content/policy_acceptance_screen.dart';
import '../notifications/notifications_screen.dart';
import '../providers/my_provider_profile_screen.dart';
import '../labour/labour_feed_screen.dart';
import '../labour/labour_requests_screen.dart';
import '../materials/material_orders_screen.dart';
import '../employment/job_search_screen.dart';
import '../employment/my_vacancies_screen.dart';
import '../property/my_property_listings_screen.dart';
import '../property/property_search_screen.dart';
import '../materials/materials_screen.dart';
import '../materials/my_material_products_screen.dart';
import '../rentals/my_rental_items_screen.dart';
import '../rentals/rental_bookings_screen.dart';
import '../rentals/rentals_screen.dart';
import '../requests/my_requests_screen.dart';
import '../requests/request_feed_screen.dart';
import '../business/create_business_screen.dart';
import '../business/members_screen.dart';
import '../../l10n/app_localizations.dart';
import '../onboarding/language_screen.dart';
import '../account/notify_channels_screen.dart';
import '../privacy/privacy_centre_screen.dart';
import '../support/support_screen.dart';
import '../verification/verification_screen.dart';
import 'mode_switch.dart';
import 'home_sections_view.dart';
import 'provider_home.dart';
import '../safety/safety_menu.dart';
import 'home_summary.dart';

/// Signed-in shell with the one bottom bar used in every mode (ADD-05, UX5-02):
/// Home · Search · Post · Activity · Messages. Unbuilt tabs say so plainly.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _checkPolicies());
  }

  /// Updated terms that need acceptance are shown once after sign-in (IW-028). If the check fails (offline,
  /// older server) the app carries on; the server still records only versions that were really accepted.
  Future<void> _checkPolicies() async {
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    try {
      final pending = await state.content.pending();
      if (pending.isNotEmpty && mounted) {
        await nav.push(MaterialPageRoute<bool>(fullscreenDialog: true, builder: (_) => PolicyAcceptanceScreen(documents: pending)));
      }
    } catch (_) {
      // Not blocking: see above.
    }
  }

  /// In-app destinations for configured Home buttons (allowlisted; no URLs).
  void _onAction(String action) {
    final t = AppLocalizations.of(context);
    switch (action) {
      case 'find_providers':
      case 'find_jobs':
        setState(() => _index = 1);
      case 'messages':
        setState(() => _index = 4);
      case 'post_job':
        setState(() => _index = 2);
      case 'my_requests':
      case 'my_quotes':
      case 'my_projects':
        setState(() => _index = 3);
      case 'become_provider':
      case 'switch_mode':
        showModalBottomSheet<void>(context: context, isScrollControlled: true, showDragHandle: true, builder: (_) => const ModeSwitchSheet());
      case 'create_business':
        Navigator.of(context).push(MaterialPageRoute<bool>(builder: (_) => const CreateBusinessScreen()));
      case 'verification':
        final state = AppScope.of(context);
        final actorId = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
        if (actorId != null) {
          Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => VerificationScreen(actorId: actorId)));
        }
      case 'support':
        Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const SupportScreen()));
      default:
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t.comingSoon)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final provider = state.providerMode;
    // Same five slots in both modes (UX5-02, ADR-017 P-1); what is behind them depends on the mode.
    final actorId = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
    // Search · Post · Activity · Messages now open the real screens (IW-024…041); without a profile they say so.
    final pages = <Widget>[
      provider ? ProviderHome(onAction: _onAction) : _HomeTab(onAction: _onAction),
      actorId == null
          ? _ComingSoon(hint: provider ? t.tabHintProviderSearch : t.tabHintCustomerSearch)
          : provider
              ? RequestFeedScreen(key: const Key('tab-feed'), actorId: actorId)
              : const ServicesScreen(key: Key('tab-services')),
      actorId == null
          ? _ComingSoon(hint: provider ? t.tabHintProviderPost : t.tabHintCustomerPost)
          : provider
              ? MyProviderProfileScreen(key: const Key('tab-profile'), actorId: actorId)
              : const ServicesScreen(key: Key('tab-post')),
      actorId == null
          ? _ComingSoon(hint: provider ? t.tabHintProviderActivity : t.tabHintCustomerActivity)
          : provider
              ? RequestFeedScreen(key: const Key('tab-quotes'), actorId: actorId, quotesOnly: true)
              : MyRequestsScreen(key: const Key('tab-requests'), actorId: actorId),
      actorId == null ? const _ComingSoon() : NotificationsScreen(key: Key('tab-inbox-$actorId'), actorId: actorId, embedded: true),
    ];
    return Scaffold(
      // Light, calm top bar in both modes (IW-143): wordmark, bell and the Customer/Business switch.
      appBar: AppBar(
        title: const BrandWordmark(size: 22, align: TextAlign.start),
        surfaceTintColor: Colors.transparent,
        actions: [
          if (actorId != null)
            IconButton(key: const Key('home-bell'), tooltip: t.navMessages, icon: const Icon(Icons.notifications_none_rounded), onPressed: () => setState(() => _index = 4)),
          const ModeSwitchButton(),
          // My account (IW-147): activity, earning, settings, help and profiles live on their own page, so Home
          // shows only what people come for.
          IconButton(
            key: const Key('account-button'),
            tooltip: t.myAccount,
            icon: const Icon(Icons.account_circle_outlined, size: 28),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => _HomeTab(onAction: _onAction, accountPage: true))),
          ),
        ],
      ),
      body: SafeArea(child: pages[_index]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: [
          NavigationDestination(icon: const Icon(Icons.home_outlined), selectedIcon: const Icon(Icons.home), label: t.navHome),
          NavigationDestination(icon: const Icon(Icons.search), label: t.navSearch),
          NavigationDestination(icon: const _PostIcon(), label: t.navPost),
          NavigationDestination(icon: const Icon(Icons.list_alt), label: t.navActivity),
          NavigationDestination(icon: const Icon(Icons.chat_bubble_outline), label: t.navMessages),
        ],
      ),
    );
  }
}

class _HomeTab extends StatelessWidget {
  const _HomeTab({required this.onAction, this.accountPage = false});

  final void Function(String action) onAction;

  /// true: the "My account" page (IW-147) — my activity, earn, account settings, profiles.
  final bool accountPage;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final me = state.me ?? const <String, dynamic>{};
    final name = me['display_name'] as String?;
    final suspended = me['status'] == 'suspended';
    final actors = (me['actors'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

    bool on(String module, String mode) => state.config.moduleOn(module, mode, fallback: false);
    void open(Widget Function(String actorId) page) {
      final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
      if (id != null) {
        Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page(id)));
      }
    }

    void openServices() => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const ServicesScreen()));

    // Main categories first, as on the design boards (IW-110b): what anyone comes to look for.
    final tiles = <Widget>[
      CategoryTile(key: const Key('services-link'), art: 'services', label: t.tileServices, size: 72, onTap: openServices),
      if (on('materials', 'customer'))
        CategoryTile(key: const Key('materials-link'), art: 'hardware', label: t.tileMaterials, size: 72, onTap: () => open((id) => MaterialsScreen(actorId: id))),
      if (on('rentals', 'customer'))
        CategoryTile(key: const Key('rentals-link'), art: 'rental', label: t.tileEquipment, size: 72, onTap: () => open((id) => RentalsScreen(actorId: id))),
      if (on('labour', 'customer'))
        CategoryTile(key: const Key('labour-link'), art: 'labour', label: t.tileWorkers, size: 72, onTap: () => open((id) => LabourRequestsScreen(actorId: id))),
      if (on('property', 'customer'))
        CategoryTile(key: const Key('property-link'), art: 'property', label: t.tileWarehouses, size: 72, onTap: () => open((id) => PropertySearchScreen(actorId: id))),
      if (on('employment', 'customer'))
        CategoryTile(key: const Key('jobs-link'), art: 'jobs', label: t.tileJobs, size: 72, onTap: () => open((id) => JobSearchScreen(actorId: id))),
    ];

    final activity = <Widget>[
      MenuTile(key: const Key('my-requests-link'), icon: Icons.assignment_outlined, title: t.myRequests, onTap: () => open((id) => MyRequestsScreen(actorId: id))),
      if (on('materials', 'customer'))
        MenuTile(key: const Key('my-material-orders-link'), icon: Icons.receipt_long, title: t.myMaterialOrders, onTap: () => open((id) => MaterialOrdersScreen(actorId: id))),
      if (on('rentals', 'customer'))
        MenuTile(key: const Key('my-rentals-link'), icon: Icons.event_note, title: t.myRentals, onTap: () => open((id) => RentalBookingsScreen(actorId: id))),
    ];

    final earn = <Widget>[
      if (on('materials', 'provider'))
        MenuTile(key: const Key('sell-materials-link'), icon: Icons.store_outlined, title: t.sellMyMaterials, onTap: () => open((id) => MyMaterialProductsScreen(actorId: id))),
      if (on('rentals', 'provider'))
        MenuTile(key: const Key('rent-out-link'), icon: Icons.storefront_outlined, title: t.rentOutEquipment, onTap: () => open((id) => MyRentalItemsScreen(actorId: id))),
      if (on('labour', 'provider'))
        MenuTile(key: const Key('supply-labour-link'), icon: Icons.groups_outlined, title: t.labSupply, onTap: () => open((id) => LabourFeedScreen(actorId: id))),
      if (on('property', 'provider'))
        MenuTile(key: const Key('list-property-link'), icon: Icons.add_business_outlined, title: t.prMyListings, onTap: () => open((id) => MyPropertyListingsScreen(actorId: id))),
      if (on('employment', 'provider'))
        MenuTile(key: const Key('post-jobs-link'), icon: Icons.post_add_outlined, title: t.jbMyVacancies, onTap: () => open((id) => MyVacanciesScreen(actorId: id))),
      if (on('advertising', 'customer'))
        MenuTile(key: const Key('advertise-link'), icon: Icons.campaign_outlined, title: t.advertiseLink, onTap: () => open((id) => MyAdsScreen(actorId: id))),
      MenuTile(key: const Key('become-provider-link'), icon: Icons.swap_horiz, title: t.homeBecomeProvider, onTap: () => onAction('become_provider')),
    ];

    final account = <Widget>[
      ListTile(key: const Key('account-phone'), leading: const IconBadge(Icons.phone_android), title: Text((me['phone_masked'] as String?) ?? '')),
      MenuTile(
        icon: Icons.language,
        title: t.language,
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const LanguageScreen(popOnSelect: true))),
      ),
      MenuTile(key: const Key('billing-link'), icon: Icons.receipt_long_outlined, title: t.billingTitle, onTap: () => open((id) => BillingScreen(actorId: id))),
      MenuTile(
        key: const Key('notify-channels-link'),
        icon: Icons.sms_outlined,
        title: t.ncTitle,
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const NotifyChannelsScreen())),
      ),
      MenuTile(
        key: const Key('privacy-centre-link'),
        icon: Icons.privacy_tip_outlined,
        title: t.privacyCentre,
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const PrivacyCentreScreen())),
      ),
      if (state.config.moduleOn('safety', state.providerMode ? 'provider' : 'customer', fallback: false))
        MenuTile(key: const Key('blocked-accounts-link'), icon: Icons.block, title: t.sfBlockedAccounts, onTap: () => open((id) => BlockedAccountsScreen(actorId: id))),
      MenuTile(
        key: const Key('help-faq-link'),
        icon: Icons.help_outline,
        title: t.helpTitle,
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const HelpScreen(audience: 'customer'))),
      ),
      MenuTile(key: const Key('help-support-link'), icon: Icons.support_agent, title: t.helpSupport, onTap: () => onAction('support')),
      MenuTile(
        key: const Key('sign-out'),
        icon: Icons.logout,
        title: t.signOut,
        // Close My account first, so the sign-in screen is what shows next (IW-147).
        onTap: () {
          Navigator.of(context).popUntil((route) => route.isFirst);
          state.signOut();
        },
      ),
      if (!state.deletionPending)
        MenuTile(
          key: const Key('delete-account'),
          icon: Icons.delete_forever_outlined,
          danger: true,
          title: t.deleteAccount,
          onTap: () => _confirmDeletion(context),
        ),
    ];

    Widget pad(Widget child) => Padding(padding: const EdgeInsets.symmetric(horizontal: 16), child: child);

    final specialists = <(String, String, String)>[
      ('D', 'welding', t.homeSpecWelding),
      ('C', 'gates', t.homeSpecGates),
      ('B', 'roofing', t.homeSpecRoofing),
      ('A', 'steel', t.homeSpecSteel),
    ];

    if (accountPage) {
      return Scaffold(
        appBar: AppBar(title: Text(t.myAccount)),
        body: SafeArea(
          // Not lazy: a short page, and every row exists at once (also for screen readers).
          child: SingleChildScrollView(
            key: const Key('account-page'),
            padding: const EdgeInsets.only(top: 8, bottom: 28),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              pad(Row(children: [
                const CircleAvatar(radius: 28, child: Icon(Icons.person_outline_rounded, size: 30)),
                const SizedBox(width: 14),
                Expanded(
                  child: Text(name == null || name.isEmpty ? t.myAccount : name, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                ),
              ])),
              const SizedBox(height: 8),
              pad(MenuGroup(title: t.homeMyActivity, children: activity)),
              pad(MenuGroup(title: t.homeEarn, children: earn)),
              pad(MenuGroup(title: t.yourAccount, children: account)),
              SectionTitle(t.yourProfiles),
              for (final actor in actors) pad(_ProfileCard(actor: actor)),
              // Hidden when the admin has switched business accounts off (IW-026); the API refuses anyway.
              if (state.config.moduleOn('business_accounts', 'customer'))
                pad(Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: OutlinedButton.icon(
                    key: const Key('create-business-button'),
                    icon: const Icon(Icons.store_mall_directory_outlined),
                    label: Text(t.createBusiness),
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute<bool>(builder: (_) => const CreateBusinessScreen())),
                  ),
                )),
            ]),
          ),
        ),
      );
    }

    return ListView(
      key: const Key('customer-home'),
      padding: const EdgeInsets.only(bottom: 28),
      children: [
        // Greeting and one big search box on white (IW-143, "PickMe වගේ සරල").
        Padding(
          key: const Key('home-hero'),
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(name == null || name.isEmpty ? t.welcome : t.welcomeName(name),
                  style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800, letterSpacing: -0.4)),
              const SizedBox(height: 2),
              Text(t.homeTagline, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
              const SizedBox(height: 14),
              _SearchPill(key: const Key('home-search'), label: t.servicesSearch, onTap: openServices),
            ],
          ),
        ),
        pad(const _DeletionPendingCard()),
        if (suspended)
          pad(Card(
            color: Theme.of(context).colorScheme.errorContainer,
            child: Padding(padding: const EdgeInsets.all(12), child: Text(t.accountSuspendedBanner)),
          )),
        pad(const _AnnouncementCard()),
        // Your activity at a glance (IW-148): only what is still going on; hidden when nothing is.
        HomeSummary(onMessages: () => onAction('messages')),
        // Open invitations first: they need an answer.
        pad(const _InvitationsCard()),
        // Sections published from the admin console for Customer Mode (IW-027).
        pad(HomeSectionsView(sections: state.config.homeCustomer, onAction: onAction)),
        // Paid adverts, always labelled Sponsored (IW-071m); hidden while advertising is off.
        pad(const SponsoredBanner(placement: 'home_banner_app', mode: 'customer')),
        SectionTitle(t.homeMainCategories, action: t.homeSeeAll, onAction: openServices),
        pad(TileGrid(perRow: 3, children: tiles)),
        SectionTitle(t.homeFindSpecialist, action: t.homeSeeAll, onAction: openServices),
        pad(_PhotoGrid(items: [
          for (final (code, photo, label) in specialists)
            _PhotoTile(
              key: Key('spec-$code'),
              photo: photo,
              label: label,
              onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => ServicesScreen(family: code, title: label))),
            ),
        ])),
        // Get quotes: the main thing a customer does.
        pad(_QuoteCard(onTap: () => onAction('post_job'))),
      ],
    );
  }

  Future<void> _confirmDeletion(BuildContext context) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final key = IdempotencyKey();
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(t.deleteAccountTitle),
        content: Text(t.deleteAccountBody),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialogContext).pop(false), child: Text(t.cancel)),
          FilledButton(
            key: const Key('delete-account-confirm'),
            style: FilledButton.styleFrom(backgroundColor: Theme.of(dialogContext).colorScheme.error),
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text(t.deleteAccountConfirm),
          ),
        ],
      ),
    );
    if (ok != true || !context.mounted) {
      return;
    }
    try {
      await state.requestAccountDeletion(key.value);
      messenger.showSnackBar(SnackBar(content: Text(t.deletionScheduled)));
    } catch (e) {
      if (context.mounted) {
        messenger.showSnackBar(SnackBar(content: Text(errorText(context, e))));
      }
    }
  }
}

/// Shown while deletion is scheduled: the person can keep the account (FR-ID-07).
class _DeletionPendingCard extends StatefulWidget {
  const _DeletionPendingCard();

  @override
  State<_DeletionPendingCard> createState() => _DeletionPendingCardState();
}

class _DeletionPendingCardState extends State<_DeletionPendingCard> {
  bool _busy = false;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    if (!state.deletionPending) {
      return const SizedBox.shrink();
    }
    final due = DateTime.tryParse((state.me?['deletion_due_at'] as String?) ?? '')?.toLocal();
    final date = due == null ? '' : '${due.year}-${due.month.toString().padLeft(2, '0')}-${due.day.toString().padLeft(2, '0')}';
    return Card(
      key: const Key('deletion-pending'),
      color: Theme.of(context).colorScheme.errorContainer,
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(t.deletionPendingTitle, style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 4),
            Text(t.deletionPendingBody(date)),
            const SizedBox(height: 8),
            FilledButton(
              key: const Key('cancel-deletion'),
              onPressed: _busy
                  ? null
                  : () async {
                      final messenger = ScaffoldMessenger.of(context);
                      setState(() => _busy = true);
                      try {
                        await state.cancelAccountDeletion();
                      } catch (e) {
                        if (context.mounted) {
                          messenger.showSnackBar(SnackBar(content: Text(errorText(context, e))));
                        }
                      } finally {
                        if (mounted) {
                          setState(() => _busy = false);
                        }
                      }
                    },
              child: Text(t.cancelDeletion),
            ),
          ],
        ),
      ),
    );
  }
}

/// One profile (personal or business) with its roles and the actions it allows.
class _ProfileCard extends StatefulWidget {
  const _ProfileCard({required this.actor});

  final Map<String, dynamic> actor;

  @override
  State<_ProfileCard> createState() => _ProfileCardState();
}

class _ProfileCardState extends State<_ProfileCard> {
  bool _busy = false;
  String? _error;
  final IdempotencyKey _providerKey = IdempotencyKey();

  Future<void> _becomeProvider() async {
    final state = AppScope.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.business.activateRole(widget.actor['id'] as String, 'SERVICE_PROVIDER', _providerKey);
      await state.refreshMe();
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
    final actor = widget.actor;
    final isBusiness = actor['type'] == 'organization';
    final roles = (actor['roles'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final hasProvider = roles.any((r) => r['role'] == 'SERVICE_PROVIDER');
    final name = actor['display_name'] as String?;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(isBusiness ? Icons.store_mall_directory_outlined : Icons.person_outline),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    [isBusiness ? t.businessProfile : t.personalProfile, if (name != null && name.isNotEmpty) name].join(' · '),
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 4),
            for (final r in roles) Text('• ${actorRoleName(t, r['role'] as String? ?? '')} — ${roleStatusName(t, r['status'] as String? ?? '')}'),
            if (_error != null) ...[const SizedBox(height: 8), ErrorBanner(message: _error!)],
            if (!hasProvider) ...[
              const SizedBox(height: 8),
              TextButton.icon(
                key: Key('become-provider-${actor['id']}'),
                icon: const Icon(Icons.handyman_outlined),
                label: Text(t.becomeProvider),
                onPressed: _busy ? null : _becomeProvider,
              ),
              Text(t.becomeProviderHelp, style: Theme.of(context).textTheme.bodySmall),
            ],
            if (isBusiness && actor['organization_id'] != null)
              TextButton.icon(
                icon: const Icon(Icons.group_outlined),
                label: Text(t.manageMembers),
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => MembersScreen(organizationId: actor['organization_id'] as String, businessName: name ?? t.businessProfile),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Open invitations to join businesses; hidden when there are none.
class _InvitationsCard extends StatefulWidget {
  const _InvitationsCard();

  @override
  State<_InvitationsCard> createState() => _InvitationsCardState();
}

class _InvitationsCardState extends State<_InvitationsCard> {
  List<Map<String, dynamic>> _items = const [];
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final items = await AppScope.of(context).business.invitations();
      if (mounted) {
        setState(() => _items = items);
      }
    } catch (_) {
      // Invitations are optional on Home; errors show when the person acts.
    }
  }

  Future<void> _accept(String membershipId) async {
    final state = AppScope.of(context);
    try {
      await state.business.acceptInvitation(membershipId);
      await state.refreshMe();
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _decline(String membershipId) async {
    final state = AppScope.of(context);
    try {
      await state.business.removeMembership(membershipId);
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_items.isEmpty && _error == null) {
      return const SizedBox.shrink();
    }
    final t = AppLocalizations.of(context);
    return Card(
      key: const Key('invitations-card'),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(t.invitations, style: Theme.of(context).textTheme.titleMedium),
            if (_error != null) ErrorBanner(message: _error!),
            for (final inv in _items) ...[
              const SizedBox(height: 8),
              Text(t.invitationFrom(inv['organization_name'] as String? ?? '', orgRoleName(t, inv['org_role'] as String? ?? ''))),
              Row(
                children: [
                  FilledButton(
                    key: Key('accept-${inv['membership_id']}'),
                    onPressed: () => _accept(inv['membership_id'] as String),
                    child: Text(t.accept),
                  ),
                  const SizedBox(width: 8),
                  TextButton(onPressed: () => _decline(inv['membership_id'] as String), child: Text(t.decline)),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _ComingSoon extends StatelessWidget {
  const _ComingSoon({this.hint});

  final String? hint;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.construction, size: 48),
            const SizedBox(height: 12),
            Text(t.comingSoon, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 8),
            Text(t.comingSoonBody, textAlign: TextAlign.center),
            if (hint != null) ...[
              const SizedBox(height: 8),
              Text(hint!, textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}

/// Announcement published from the admin console (CFG-04 announcement). Plain text only.
class _AnnouncementCard extends StatelessWidget {
  const _AnnouncementCard();

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final text = RemoteConfig.pick(state.config.announcementText, state.locale?.languageCode ?? 'en');
    if (!state.config.announcement || text.isEmpty) {
      return const SizedBox.shrink();
    }
    return Card(
      key: const Key('announcement'),
      color: Theme.of(context).colorScheme.secondaryContainer,
      child: ListTile(
        leading: const Icon(Icons.campaign_outlined),
        title: Text(AppLocalizations.of(context).announcementLabel),
        subtitle: Text(text),
      ),
    );
  }
}

/// Round orange "+" in the middle of the bottom bar, as on the design boards (IW-110a).
class _PostIcon extends StatelessWidget {
  const _PostIcon();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 40,
      height: 40,
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.secondary,
        shape: BoxShape.circle,
        boxShadow: const [BoxShadow(color: Color(0x40FF5A00), blurRadius: 10, offset: Offset(0, 3))],
      ),
      child: Icon(Icons.add, color: Theme.of(context).colorScheme.onSecondary, size: 26),
    );
  }
}

/// Search field look-alike that opens the services search (white pill with a filter mark, IW-110f).
class _SearchPill extends StatelessWidget {
  const _SearchPill({super.key, required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Semantics(
      button: true,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: Theme.of(context).brightness == Brightness.dark ? scheme.surfaceContainerHighest : Brand.soft,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(18),
          child: SizedBox(
            height: 54,
            child: Row(children: [
              const SizedBox(width: 16),
              Icon(Icons.search_rounded, color: scheme.onSurfaceVariant),
              const SizedBox(width: 10),
              Expanded(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: scheme.onSurfaceVariant, fontSize: 15))),
              Container(width: 1, height: 26, color: scheme.outlineVariant),
              Padding(padding: const EdgeInsets.symmetric(horizontal: 14), child: Icon(Icons.tune_rounded, color: scheme.onSurface)),
            ]),
          ),
        ),
      ),
    );
  }
}

/// Two-by-two grid of photo tiles (IW-110f).
class _PhotoGrid extends StatelessWidget {
  const _PhotoGrid({required this.items});

  final List<Widget> items;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < items.length; i += 2) {
      rows.add(Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Row(children: [
          Expanded(child: items[i]),
          const SizedBox(width: 12),
          Expanded(child: i + 1 < items.length ? items[i + 1] : const SizedBox.shrink()),
        ]),
      ));
    }
    return Column(children: rows);
  }
}

/// Photo with its name on a dark fade and a small arrow (sample photos in assets/photos, ADD-118).
class _PhotoTile extends StatelessWidget {
  const _PhotoTile({super.key, required this.photo, required this.label, required this.onTap});

  final String photo;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      excludeSemantics: true,
      child: AspectRatio(
        aspectRatio: 1.45,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(20),
          child: Material(
            color: Brand.ink,
            child: InkWell(
              onTap: onTap,
              child: Stack(fit: StackFit.expand, children: [
                Image.asset('assets/photos/$photo.jpg', fit: BoxFit.cover, excludeFromSemantics: true,
                    errorBuilder: (context, error, stack) => const ColoredBox(color: Brand.ink)),
                const DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.bottomCenter,
                      end: Alignment.topCenter,
                      colors: [Color(0xCC000000), Color(0x00000000)],
                      stops: [0, 0.65],
                    ),
                  ),
                ),
                Positioned(
                  left: 12,
                  right: 10,
                  bottom: 10,
                  child: Row(children: [
                    Expanded(
                      child: Text(label, maxLines: 2, overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16, height: 1.15)),
                    ),
                    Container(
                      width: 30,
                      height: 30,
                      decoration: const BoxDecoration(color: Colors.white, shape: BoxShape.circle),
                      child: const Icon(Icons.north_east_rounded, size: 17, color: Brand.ink),
                    ),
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

/// "Get quotes" card (IW-110f): black card, orange button — the main thing a customer does.
class _QuoteCard extends StatelessWidget {
  const _QuoteCard({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Card(
      key: const Key('home-quote-card'),
      color: Brand.ink,
      margin: const EdgeInsets.only(top: 4),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(18),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(t.homeQuoteTitle, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800, color: Colors.white)),
                const SizedBox(height: 4),
                Text(t.homeQuoteBody, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: const Color(0xB3FFFFFF))),
              ]),
            ),
            const SizedBox(width: 12),
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(color: Brand.action, borderRadius: BorderRadius.circular(16)),
              child: const Icon(Icons.add_rounded, color: Colors.white, size: 28),
            ),
          ]),
        ),
      ),
    );
  }
}
