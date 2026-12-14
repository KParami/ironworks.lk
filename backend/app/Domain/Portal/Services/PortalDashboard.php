<?php

namespace App\Domain\Portal\Services;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Jobs\Services\RequestService;
use App\Domain\Labour\Services\LabourService;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Services\MaterialService;
use App\Domain\Materials\Services\RfqService;
use App\Domain\Portal\Support\PortalRoles;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Rentals\Services\RentalService;
use App\Support\Api\DomainException;
use App\Support\Quantity;

/**
 * Seller portal home (IW-051a): one section per selling role with "what needs me now" numbers. Every number comes from
 * the same domain services the app uses, called as the signed-in person for the chosen profile, so the website can never
 * show more than the app would. A service that refuses (role still being checked, no provider profile yet, member
 * without the right) gives "—" instead of a number. Switched-off modules are not queried at all.
 */
class PortalDashboard
{
    public function __construct(
        private readonly FeatureGate $gate,
        private readonly ActorAccess $access,
        private readonly RequestService $requests,
        private readonly MaterialService $materials,
        private readonly RfqService $rfqs,
        private readonly RentalService $rentals,
        private readonly LabourService $labour,
        private readonly PropertyService $property,
        private readonly EmploymentService $employment,
    ) {}

    /** @return list<array{role: string, status: string, on: bool, stats: list<array{key: string, n: ?int}>}> */
    public function sections(User $u, Actor $a): array
    {
        $out = [];
        foreach (PortalRoles::of($a) as $r) {
            $on = $this->gate->enabled(PortalRoles::MODULE[$r['role']], 'provider');
            $out[] = $r + ['on' => $on, 'stats' => $on ? $this->stats($r['role'], $u, $a) : []];
        }

        return $out;
    }

    /** Unpaid invoices, or null when this member may not see billing. */
    public function unpaidInvoices(User $u, Actor $a): ?int
    {
        if (! $this->access->can($u, $a, OrgAbility::ManageBilling)) {
            return null;
        }

        return Invoice::query()->where('actor_id', $a->id)->where('status', 'issued')->count();
    }

    /** @return list<array{key: string, n: ?int}> */
    private function stats(string $role, User $u, Actor $a): array
    {
        $s = fn (string $key, callable $f) => ['key' => $key, 'n' => $this->n($f)];

        return match ($role) {
            'SERVICE_PROVIDER' => [
                $s('new_requests', fn () => $this->requests->feed($u, $a)->count()),
                $s('active_quotes', fn () => $this->requests->myQuotes($u, $a)->where('status', 'active')->count()),
            ],
            'MATERIAL_SUPPLIER' => [
                $s('orders_to_confirm', fn () => $this->materials->orders($u, $a, 'supplier')->where('status', 'placed')->count()),
                $s('quote_requests', fn () => $this->rfqs->feed($u, $a, [])->count()),
                $s('low_stock', fn () => $this->materials->myProducts($u, $a)->filter(fn (MaterialProduct $p) => $p->low_stock_at !== null
                    && Quantity::toMilli((string) $p->stock) <= Quantity::toMilli((string) $p->low_stock_at))->count()),
            ],
            'TOOL_RENTAL_PROVIDER' => [
                $s('booking_requests', fn () => $this->rentals->bookings($u, $a, 'provider')->where('status', 'requested')->count()),
                $s('on_hire', fn () => $this->rentals->bookings($u, $a, 'provider')->whereIn('status', ['confirmed', 'active'])->count()),
            ],
            'LABOUR_PROVIDER' => [
                $s('open_labour', fn () => $this->labour->feed($u, $a, null)->count()),
                $s('active_offers', fn () => $this->labour->myOffers($u, $a)->where('status', 'active')->count()),
                $s('workers', fn () => $this->labour->workers($u, $a)->count()),
            ],
            'PROPERTY_PROVIDER' => [
                $s('open_inquiries', fn () => $this->property->ownerInquiries($u, $a, null)->whereIn('status', PropertyInquiry::OPEN)->count()),
                $s('live_listings', fn () => $this->property->myListings($u, $a)->where('status', 'published')->count()),
            ],
            'EMPLOYER' => [
                $s('new_applications', fn () => (int) $this->employment->myVacancies($u, $a)
                    ->sum(fn (JobVacancy $v) => (int) (($v->getAttribute('application_counts') ?? [])['submitted'] ?? 0))),
                $s('open_vacancies', fn () => $this->employment->myVacancies($u, $a)->where('status', 'published')->count()),
            ],
            'ADVERTISER' => [
                $s('ads_in_progress', function () use ($u, $a) {
                    $this->access->authorize($u, $a, OrgAbility::ManageBilling, false);

                    return AdCampaign::query()->where('actor_id', $a->id)->whereIn('status', ['submitted', 'awaiting_payment', 'paid'])->count();
                }),
            ],
            default => [],
        };
    }

    private function n(callable $f): ?int
    {
        try {
            return (int) $f();
        } catch (DomainException) {
            return null;
        }
    }
}
