import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../core/remote_config.dart';
import '../../ui/labels.dart';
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
    final scheme = Theme.of(context).colorScheme;
    return Scaffold(
      appBar: AppBar(
        title: Text(t.appTitle),
        backgroundColor: provider ? scheme.tertiaryContainer : null,
        actions: const [ModeSwitchButton()],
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
  const _HomeTab({required this.onAction});

  final void Function(String action) onAction;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final me = state.me ?? const <String, dynamic>{};
    final name = me['display_name'] as String?;
    final suspended = me['status'] == 'suspended';
    final actors = (me['actors'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

    return ListView(
      key: const Key('customer-home'),
      padding: const EdgeInsets.all(16),
      children: [
        Text(name == null || name.isEmpty ? t.welcome : t.welcomeName(name), style: Theme.of(context).textTheme.headlineSmall),
        const _DeletionPendingCard(),
        // Sections published from the admin console for Customer Mode (IW-027).
        HomeSectionsView(sections: state.config.homeCustomer, onAction: onAction),
        // Paid adverts, always labelled Sponsored (IW-071m); hidden while advertising is off.
        const SponsoredBanner(placement: 'home_banner_app', mode: 'customer'),
        const SizedBox(height: 12),
        if (suspended)
          Card(
            color: Theme.of(context).colorScheme.errorContainer,
            child: Padding(padding: const EdgeInsets.all(12), child: Text(t.accountSuspendedBanner)),
          ),
        const _AnnouncementCard(),
        // Open invitations first: they need an answer.
        const _InvitationsCard(),
        _JourneyCard(icon: Icons.handyman, title: t.journeyFindWork, hint: t.journeyFindWorkHint),
        _JourneyCard(icon: Icons.person_search, title: t.journeyFindSomeone, hint: t.journeyFindSomeoneHint),
        const SizedBox(height: 16),
        Text(t.yourAccount, style: Theme.of(context).textTheme.titleMedium),
        ListTile(leading: const Icon(Icons.phone_android), title: Text((me['phone_masked'] as String?) ?? '')),
        Text(t.yourProfiles, style: Theme.of(context).textTheme.titleMedium),
        for (final actor in actors) _ProfileCard(actor: actor),
        const SizedBox(height: 8),
        // Hidden when the admin has switched business accounts off (IW-026); the API refuses anyway.
        if (state.config.moduleOn('business_accounts', 'customer'))
          OutlinedButton.icon(
            key: const Key('create-business-button'),
            icon: const Icon(Icons.store_mall_directory_outlined),
            label: Text(t.createBusiness),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<bool>(builder: (_) => const CreateBusinessScreen())),
          ),
        const Divider(),
        ListTile(
          leading: const Icon(Icons.language),
          title: Text(t.language),
          onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const LanguageScreen(popOnSelect: true))),
        ),
        ListTile(
          key: const Key('billing-link'),
          leading: const Icon(Icons.receipt_long_outlined),
          title: Text(t.billingTitle),
          onTap: () {
            final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
            if (id != null) {
              Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => BillingScreen(actorId: id)));
            }
          },
        ),
        if (state.config.moduleOn('advertising', 'customer', fallback: false))
          ListTile(
            key: const Key('advertise-link'),
            leading: const Icon(Icons.campaign_outlined),
            title: Text(t.advertiseLink),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyAdsScreen(actorId: id)));
              }
            },
          ),
        ListTile(
          key: const Key('my-requests-link'),
          leading: const Icon(Icons.assignment_outlined),
          title: Text(t.myRequests),
          onTap: () {
            final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
            if (id != null) {
              Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyRequestsScreen(actorId: id)));
            }
          },
        ),
        // Building materials (IW-093m): shown only while staff have switched the materials module on.
        if (state.config.moduleOn('materials', 'customer', fallback: false)) ...[
          ListTile(
            key: const Key('materials-link'),
            leading: const Icon(Icons.inventory_2_outlined),
            title: Text(t.buyMaterials),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MaterialsScreen(actorId: id)));
              }
            },
          ),
          ListTile(
            key: const Key('my-material-orders-link'),
            leading: const Icon(Icons.receipt_long),
            title: Text(t.myMaterialOrders),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MaterialOrdersScreen(actorId: id)));
              }
            },
          ),
        ],
        if (state.config.moduleOn('materials', 'provider', fallback: false))
          ListTile(
            key: const Key('sell-materials-link'),
            leading: const Icon(Icons.store_outlined),
            title: Text(t.sellMyMaterials),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyMaterialProductsScreen(actorId: id)));
              }
            },
          ),
        // Industrial property (IW-081m): shown only while staff have switched the property module on.
        if (state.config.moduleOn('property', 'customer', fallback: false))
          ListTile(
            key: const Key('property-link'),
            leading: const Icon(Icons.warehouse_outlined),
            title: Text(t.prFind),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => PropertySearchScreen(actorId: id)));
              }
            },
          ),
        if (state.config.moduleOn('property', 'provider', fallback: false))
          ListTile(
            key: const Key('list-property-link'),
            leading: const Icon(Icons.add_business_outlined),
            title: Text(t.prMyListings),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyPropertyListingsScreen(actorId: id)));
              }
            },
          ),
        // Employment (IW-094m): shown only while staff have switched the employment module on.
        if (state.config.moduleOn('employment', 'customer', fallback: false))
          ListTile(
            key: const Key('jobs-link'),
            leading: const Icon(Icons.work_outline),
            title: Text(t.jbFindJobs),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => JobSearchScreen(actorId: id)));
              }
            },
          ),
        if (state.config.moduleOn('employment', 'provider', fallback: false))
          ListTile(
            key: const Key('post-jobs-link'),
            leading: const Icon(Icons.post_add_outlined),
            title: Text(t.jbMyVacancies),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyVacanciesScreen(actorId: id)));
              }
            },
          ),
        // Labour supply (IW-092m): shown only while staff have switched the labour module on.
        if (state.config.moduleOn('labour', 'customer', fallback: false))
          ListTile(
            key: const Key('labour-link'),
            leading: const Icon(Icons.engineering_outlined),
            title: Text(t.labHireWorkers),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourRequestsScreen(actorId: id)));
              }
            },
          ),
        if (state.config.moduleOn('labour', 'provider', fallback: false))
          ListTile(
            key: const Key('supply-labour-link'),
            leading: const Icon(Icons.groups_outlined),
            title: Text(t.labSupply),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourFeedScreen(actorId: id)));
              }
            },
          ),
        // Equipment rental (IW-091m): shown only while staff have switched the rental module on.
        if (state.config.moduleOn('rentals', 'customer', fallback: false)) ...[
          ListTile(
            key: const Key('rentals-link'),
            leading: const Icon(Icons.construction),
            title: Text(t.rentEquipment),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RentalsScreen(actorId: id)));
              }
            },
          ),
          ListTile(
            key: const Key('my-rentals-link'),
            leading: const Icon(Icons.event_note),
            title: Text(t.myRentals),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RentalBookingsScreen(actorId: id)));
              }
            },
          ),
        ],
        if (state.config.moduleOn('rentals', 'provider', fallback: false))
          ListTile(
            key: const Key('rent-out-link'),
            leading: const Icon(Icons.storefront_outlined),
            title: Text(t.rentOutEquipment),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyRentalItemsScreen(actorId: id)));
              }
            },
          ),
        ListTile(
          key: const Key('services-link'),
          leading: const Icon(Icons.handyman_outlined),
          title: Text(t.servicesTitle),
          onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const ServicesScreen())),
        ),
        ListTile(
          key: const Key('help-faq-link'),
          leading: const Icon(Icons.help_outline),
          title: Text(t.helpTitle),
          onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const HelpScreen(audience: 'customer'))),
        ),
        ListTile(
          key: const Key('help-support-link'),
          leading: const Icon(Icons.support_agent),
          title: Text(t.helpSupport),
          onTap: () => onAction('support'),
        ),
        if (state.config.moduleOn('safety', state.providerMode ? 'provider' : 'customer', fallback: false))
          ListTile(
            key: const Key('blocked-accounts-link'),
            leading: const Icon(Icons.block),
            title: Text(t.sfBlockedAccounts),
            onTap: () {
              final id = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
              if (id != null) {
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => BlockedAccountsScreen(actorId: id)));
              }
            },
          ),
        ListTile(
          key: const Key('notify-channels-link'),
          leading: const Icon(Icons.sms_outlined),
          title: Text(t.ncTitle),
          onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const NotifyChannelsScreen())),
        ),
        ListTile(
          key: const Key('privacy-centre-link'),
          leading: const Icon(Icons.privacy_tip_outlined),
          title: Text(t.privacyCentre),
          onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const PrivacyCentreScreen())),
        ),
        ListTile(
          key: const Key('sign-out'),
          leading: const Icon(Icons.logout),
          title: Text(t.signOut),
          onTap: state.signOut,
        ),
        if (!state.deletionPending)
          ListTile(
            key: const Key('delete-account'),
            leading: Icon(Icons.delete_forever_outlined, color: Theme.of(context).colorScheme.error),
            title: Text(t.deleteAccount),
            onTap: () => _confirmDeletion(context),
          ),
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

class _JourneyCard extends StatelessWidget {
  const _JourneyCard({required this.icon, required this.title, required this.hint});

  final IconData icon;
  final String title;
  final String hint;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Card(
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        leading: Icon(icon, size: 36),
        title: Text(title, style: Theme.of(context).textTheme.titleMedium),
        subtitle: Text('$hint\n${t.comingSoon}'),
        isThreeLine: true,
        enabled: false,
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
