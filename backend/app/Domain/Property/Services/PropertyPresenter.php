<?php

namespace App\Domain\Property\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseEvent;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyMessage;
use App\Domain\Property\Models\PropertyViewing;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Verification\Services\VerificationService;
use App\Support\Money;

/**
 * Property shapes for the API and the website (IW-081). The public shape never contains the exact address or exact map
 * point (WH-08); only the owner, or a seeker the owner disclosed it to / with a confirmed viewing, gets the address.
 */
class PropertyPresenter
{
    public function __construct(private readonly PropertyService $property) {}

    private function category(string $id): array
    {
        static $cache = [];
        $l = app()->getLocale();

        return $cache[$id.$l] ??= (function () use ($id, $l) {
            $c = Category::query()->find($id);

            return ['code' => $c?->code, 'title' => (string) $c?->label($l)];
        })();
    }

    /** @return array<string, mixed> */
    public function listing(PropertyListing $p, bool $owner = false): array
    {
        $l = app()->getLocale();
        $out = [
            'id' => $p->id, 'number' => $p->number, 'category' => $this->category($p->category_id), 'for_rent' => $p->for_rent, 'for_lease' => $p->for_lease,
            'lister' => $p->lister, 'title' => $p->title, 'description' => $p->description, 'source_locale' => $p->source_locale,
            'district' => ['code' => $p->district, 'name' => SriLankaGeo::DISTRICTS[$p->district][$l] ?? $p->district], 'town' => $p->town,
            'approx_point' => $p->public_lat === null ? null : ['lat' => (float) $p->public_lat, 'lng' => (float) $p->public_lng, 'approximate' => true],
            'floor_area' => $p->floor_area, 'area_unit' => $p->area_unit, 'land_area' => $p->land_area, 'land_unit' => $p->land_unit,
            'clear_height_m' => $p->clear_height_m, 'road_width_ft' => $p->road_width_ft, 'truck_access' => $p->truck_access, 'loading_docks' => $p->loading_docks,
            'floor_capacity' => $p->floor_capacity, 'three_phase' => $p->three_phase, 'power_kva' => $p->power_kva, 'water' => $p->water,
            'security' => $p->security, 'fire_safety' => $p->fire_safety, 'parking' => $p->parking, 'office' => $p->office, 'toilets' => $p->toilets,
            'condition' => $p->condition, 'permitted_uses' => $p->permitted_uses, 'accessibility' => $p->accessibility,
            'available_from' => $p->available_from->toDateString(), 'occupancy' => $p->occupancy,
            'price' => [
                'period' => $p->price_period, 'rent' => $p->rent, 'deposit' => $p->deposit, 'advance' => $p->advance, 'service_charge' => $p->service_charge,
                'utilities' => $p->utilities, 'taxes_note' => $p->taxes_note, 'min_lease_months' => $p->min_lease_months, 'notice_days' => $p->notice_days,
                'renewal_terms' => $p->renewal_terms,
                // Known upfront costs only; unknown items stay null and are shown as "ask the owner" (WH-03).
                'upfront_known' => $this->sum([$p->deposit, $p->advance]),
            ],
            'owner' => ['actor_id' => $p->actor_id, 'name' => RentalPresenter::providerName($p->actor_id),
                'verification' => VerificationService::publicScope($p->actor_id, Role::PropertyProvider->value)],
            'published_at' => $p->published_at?->utc()->toIso8601ZuluString(), 'confirmed_at' => $p->confirmed_at?->utc()->toIso8601ZuluString(),
        ];
        if ($owner) {
            $point = $p->exact_point === null ? null : array_map('floatval', explode(',', $p->exact_point));
            $out += ['status' => $p->status, 'staff_note' => $p->staff_note, 'exact_address' => $p->exact_address,
                'exact_point' => $point === null ? null : ['lat' => $point[0], 'lng' => $point[1]], 'exclusive_viewings' => $p->exclusive_viewings,
                'expires_at' => $p->expires_at?->utc()->toIso8601ZuluString(), 'open_inquiries' => (int) ($p->open_inquiries ?? 0)];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function inquiry(PropertyInquiry $i, string $side): array
    {
        $out = [
            'id' => $i->id, 'number' => $i->number, 'side' => $side, 'status' => $i->status, 'purpose' => $i->purpose, 'area_needed' => $i->area_needed,
            'move_in' => $i->move_in?->toDateString(), 'duration_months' => $i->duration_months, 'budget' => $i->budget, 'intended_use' => $i->intended_use,
            'message' => $i->message, 'decline_reason' => $i->decline_reason, 'address_shared' => $i->address_shared_at !== null,
            'created_at' => $i->created_at->utc()->toIso8601ZuluString(),
            'listing' => ['id' => $i->listing->id, 'number' => $i->listing->number, 'title' => $i->listing->title, 'town' => $i->listing->town,
                'owner' => RentalPresenter::providerName($i->listing->actor_id)],
            'viewings' => $i->relationLoaded('viewings') ? $i->viewings->map(fn (PropertyViewing $v) => $this->viewing($v))->values()->all() : [],
        ];
        // The seeker's identity is shown to the owner only as "a seeker" — no phone or NIC (WH-05).
        if ($side === 'seeker') {
            $out['exact_address'] = $this->property->addressVisibleToSeeker($i) ? $i->listing->exact_address : null;
        } else {
            $out['seeker'] = RentalPresenter::providerName($i->seeker_actor_id);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function viewing(PropertyViewing $v): array
    {
        return ['id' => $v->id, 'status' => $v->status, 'starts_at' => $v->starts_at->utc()->toIso8601ZuluString(), 'ends_at' => $v->ends_at->utc()->toIso8601ZuluString(),
            'local' => $v->starts_at->timezone('Asia/Colombo')->format('Y-m-d H:i').'–'.$v->ends_at->timezone('Asia/Colombo')->format('H:i'),
            'previous_start' => $v->alt_starts_at?->utc()->toIso8601ZuluString(), 'proposed_by' => $v->proposed_by, 'cancelled_by' => $v->cancelled_by,
            'cancel_reason' => $v->cancel_reason];
    }

    /** @return array<string, mixed> */
    public function message(PropertyMessage $m, string $actorId): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $actorId, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(),
            'read' => $m->read_at !== null];
    }

    /** @return array<string, mixed> */
    public function offer(PropertyLeaseOffer $o): array
    {
        return ['id' => $o->id, 'inquiry_id' => $o->inquiry_id, 'version' => $o->version, 'status' => $o->status, 'unit' => $o->unit,
            'start_date' => $o->start_date->toDateString(), 'end_date' => $o->end_date->toDateString(), 'rent' => $o->rent, 'rent_period' => $o->rent_period,
            'payment_schedule' => $o->payment_schedule, 'deposit' => $o->deposit, 'advance' => $o->advance, 'fees' => $o->fees, 'inclusions' => $o->inclusions,
            'restrictions' => $o->restrictions, 'maintenance' => $o->maintenance, 'notice_days' => $o->notice_days, 'renewal' => $o->renewal,
            'conditions' => $o->conditions, 'valid_until' => $o->valid_until->toDateString(), 'sent_at' => $o->created_at->utc()->toIso8601ZuluString()];
    }

    /** @return array<string, mixed> */
    public function lease(PropertyLease $l, string $side, bool $withEvents = false): array
    {
        $out = ['id' => $l->id, 'number' => $l->number, 'side' => $side, 'status' => $l->status, 'start_date' => $l->start_date->toDateString(),
            'end_date' => $l->end_date->toDateString(), 'terms_version' => $l->terms_version, 'acknowledged_at' => $l->acknowledged_at->utc()->toIso8601ZuluString(),
            'confirmed_at' => $l->confirmed_at?->utc()->toIso8601ZuluString(), 'closed_reason' => $l->closed_reason, 'closed_by' => $l->closed_by,
            'listing' => ['id' => $l->listing_id, 'number' => $l->listing->number, 'title' => $l->listing->title, 'town' => $l->listing->town],
            'other_party' => RentalPresenter::providerName($side === 'owner' ? $l->seeker_actor_id : $l->owner_actor_id),
            'offer' => $this->offer($l->offer)];
        if ($withEvents) {
            $out['events'] = $l->events->map(fn (PropertyLeaseEvent $e) => ['id' => $e->id, 'side' => $e->side, 'kind' => $e->kind, 'body' => $e->body,
                'amount' => $e->amount, 'event_date' => $e->event_date?->toDateString(), 'created_at' => $e->created_at->utc()->toIso8601ZuluString()])->values()->all();
            // The exact address is shared once the seeker holds a lease record.
            $out['exact_address'] = $l->listing->exact_address;
        }

        return $out;
    }

    /** @param list<?string> $parts */
    private function sum(array $parts): ?string
    {
        $known = array_filter($parts, fn ($x) => $x !== null);
        if ($known === []) {
            return null;
        }

        return Money::fromCents(array_sum(array_map(fn ($x) => Money::toCents((string) $x), $known)));
    }
}
