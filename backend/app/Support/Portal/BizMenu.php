<?php

namespace App\Support\Portal;

use App\Domain\Identity\Models\Actor;
use App\Domain\Portal\Support\PortalRoles;

/**
 * Side menu of "My business" (IW-130): one group per ACTIVE selling role of the chosen profile, then money/account.
 * Only links the profile may open are listed (roles still being checked get none; modules switched off are hidden).
 */
final class BizMenu
{
    /** route name, extra routes that mark it current, icon, label key — per role */
    private const LINKS = [
        'SERVICE_PROVIDER' => [
            ['site.biz.requests', ['site.biz.request'], 'i-quote', 'site.bz_requests'],
            ['site.biz.quotes', ['site.biz.quotes.thread', 'site.biz.quote'], 'i-chat', 'site.bz_quotes'],
            ['site.biz.profile', [], 'i-store', 'site.bz_profile'],
        ],
        'MATERIAL_SUPPLIER' => [
            ['site.biz.hw.products', ['site.biz.hw.product', 'site.biz.hw.product.new'], 'i-hardware', 'site.hw_products'],
            ['site.biz.hw.orders', ['site.biz.hw.order'], 'i-truck', 'site.hw_orders'],
            ['site.biz.hw.boq', ['site.biz.hw.boq.request'], 'i-list', 'site.hw_boq'],
            ['site.biz.hw.boq.quotes', ['site.biz.hw.boq.thread'], 'i-chat', 'site.hw_boq_quotes'],
        ],
        'TOOL_RENTAL_PROVIDER' => [
            ['site.biz.rt.items', ['site.biz.rt.item', 'site.biz.rt.item.new'], 'i-rental', 'site.rt_items'],
            ['site.biz.rt.bookings', ['site.biz.rt.booking'], 'i-list', 'site.rt_bookings'],
        ],
        'LABOUR_PROVIDER' => [
            ['site.biz.lb.feed', ['site.biz.lb.request'], 'i-quote', 'site.lw_feed'],
            ['site.biz.lb.offers', ['site.biz.lb.offer', 'site.biz.lb.work'], 'i-chat', 'site.lw_offers'],
            ['site.biz.lb.workers', ['site.biz.lb.worker', 'site.biz.lb.worker.new'], 'i-labour', 'site.lw_workers'],
        ],
        'PROPERTY_PROVIDER' => [
            ['site.biz.pr.listings', ['site.biz.pr.listing', 'site.biz.pr.listing.new'], 'i-property', 'site.prw_places'],
            ['site.biz.pr.inquiries', ['site.biz.pr.inquiry'], 'i-chat', 'site.prw_inquiries'],
            ['site.biz.pr.leases', ['site.biz.pr.lease'], 'i-key', 'site.prw_leases'],
        ],
        'EMPLOYER' => [
            ['site.biz.em.vacancies', ['site.biz.em.vacancy', 'site.biz.em.application'], 'i-jobs', 'site.emw_vacancies'],
            ['site.biz.em.vacancy.new', [], 'i-plus', 'site.emw_new'],
        ],
        'ADVERTISER' => [
            ['site.biz.ads', ['site.biz.ad', 'site.biz.ad.new'], 'i-megaphone', 'site.adw_ads'],
        ],
    ];

    /** @return list<string> active selling roles of the profile, in menu order */
    public static function roles(Actor $actor): array
    {
        return array_values(array_map(fn ($r) => $r['role'],
            array_filter(PortalRoles::of($actor), fn ($r) => $r['status'] === 'active')));
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, bool>  $moduleOn  role => module switched on (missing = on)
     * @param  bool  $canSwitch  the person has more than one selling profile
     * @return list<array<string, mixed>>
     */
    public static function items(array $roles, array $moduleOn, bool $canSwitch = false): array
    {
        $out = [['route' => 'site.portal.home', 'match' => ['site.portal.home'], 'icon' => 'i-home', 'label' => __('site.dash_overview')]];
        foreach ($roles as $role) {
            if (! isset(self::LINKS[$role]) || ($moduleOn[$role] ?? true) === false) {
                continue;
            }
            $out[] = ['head' => true, 'label' => __('site.pt_role_'.$role)];
            foreach (self::LINKS[$role] as [$route, $more, $icon, $label]) {
                $out[] = ['route' => $route, 'match' => array_merge([$route], $more), 'icon' => $icon, 'label' => __($label)];
            }
        }
        $out[] = ['head' => true, 'label' => __('site.dash_g_account')];
        if ($roles !== []) {
            $out[] = ['route' => 'site.biz.billing', 'match' => ['site.biz.billing', 'site.biz.invoice', 'site.biz.billing.profile'], 'icon' => 'i-invoice', 'label' => __('site.adw_invoices')];
            $out[] = ['route' => 'site.biz.safety.blocks', 'match' => ['site.biz.safety.blocks'], 'icon' => 'i-ban', 'label' => __('site.sf_blocked_accounts')];
        }
        $out[] = ['route' => 'site.portal.start', 'match' => ['site.portal.start'], 'icon' => 'i-plus', 'label' => __('site.ss_add_more')];
        if ($canSwitch) {
            $out[] = ['route' => 'site.portal.choose', 'match' => ['site.portal.choose'], 'icon' => 'i-user', 'label' => __('site.pt_switch')];
        }

        return $out;
    }
}
