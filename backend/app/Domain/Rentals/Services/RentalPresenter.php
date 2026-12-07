<?php

namespace App\Domain\Rentals\Services;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Rentals\Models\RentalBlock;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalCharge;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Models\RentalMessage;
use App\Domain\Rentals\Models\RentalRecord;
use App\Domain\Rentals\Models\RentalUnit;
use App\Domain\Verification\Services\VerificationService;

/**
 * What each side may see. Public: item, rates, disclosed charges, district/area, provider's public name and what was
 * verified — never serial numbers, exact address or phone. Owner: plus units (with serials) and calendar blocks.
 */
class RentalPresenter
{
    private function district(?string $code, string $locale): ?array
    {
        return $code === null ? null : ['code' => $code, 'name' => SriLankaGeo::DISTRICTS[$code][$locale] ?? $code];
    }

    public static function providerName(string $actorId): string
    {
        $p = ProviderProfile::query()->where('actor_id', $actorId)->whereNull('hidden_at')->value('public_name');
        if ($p !== null) {
            return $p;
        }
        $a = Actor::query()->with(['organization', 'user.profile'])->find($actorId);

        return $a?->organization?->displayName() ?? ($a?->user?->profile?->display_name ?? '');
    }

    /** @return array<string, mixed> */
    public function item(RentalItem $i, string $locale, bool $owner = false, ?int $available = null): array
    {
        $out = [
            'id' => $i->id, 'title' => $i->title, 'description' => $i->description, 'source_locale' => $i->source_locale,
            'category' => ['code' => $i->category->code, 'title' => $i->category->label($locale)],
            'brand' => $i->brand, 'model' => $i->model, 'specs' => $i->specs, 'condition' => $i->condition,
            'district' => $this->district($i->district, $locale), 'area' => $i->area, 'delivery' => $i->delivery, 'operator' => $i->operator,
            'rates' => ['day' => $i->rate_day, 'week' => $i->rate_week, 'month' => $i->rate_month, 'hour' => $i->rate_hour],
            'deposit' => $i->deposit, 'charges_note' => $i->charges_note, 'min_days' => $i->min_days,
            'provider' => ['actor_id' => $i->actor_id, 'name' => self::providerName($i->actor_id),
                'verification' => VerificationService::publicScope($i->actor_id, Role::ToolRentalProvider->value)],
        ];
        if ($available !== null) {
            $out['available_units'] = $available;
        }
        if ($owner) {
            $out += ['published' => $i->published, 'hidden_reason' => $i->hidden_reason,
                'units' => $i->units->sortBy('code')->map(fn (RentalUnit $u) => $this->unit($u))->values()->all()];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function unit(RentalUnit $u): array
    {
        return ['id' => $u->id, 'code' => $u->code, 'serial' => $u->serial, 'condition_note' => $u->condition_note, 'status' => $u->status]
            + ($u->relationLoaded('blocks') ? ['blocks' => $u->blocks->map(fn (RentalBlock $b) => $this->block($b))->values()->all()] : []);
    }

    /** @return array<string, mixed> */
    public function block(RentalBlock $b): array
    {
        return ['id' => $b->id, 'kind' => $b->kind, 'start_date' => $b->start_date->toDateString(), 'end_date' => $b->end_date->toDateString(),
            'booking_id' => $b->booking_id, 'note' => $b->note];
    }

    /** @return array<string, mixed> */
    public function booking(RentalBooking $b, string $locale, string $viewerActorId): array
    {
        $side = $viewerActorId === $b->provider_actor_id ? 'provider' : 'customer';
        $out = [
            'id' => $b->id, 'number' => $b->number, 'side' => $side, 'status' => $b->status,
            'item' => ['id' => $b->item_id, 'title' => $b->item->title],
            'provider_name' => self::providerName($b->provider_actor_id),
            'quantity' => $b->quantity, 'start_date' => $b->start_date->toDateString(), 'end_date' => $b->end_date->toDateString(),
            'proposed_start' => $b->proposed_start?->toDateString(), 'proposed_end' => $b->proposed_end?->toDateString(),
            'extension_end' => $b->extension_end?->toDateString(),
            'delivery' => $b->delivery, 'with_operator' => $b->with_operator, 'site_district' => $this->district($b->site_district, $locale), 'site_area' => $b->site_area,
            'purpose' => $b->purpose, 'site_access' => $b->site_access,
            'rates' => ['day' => $b->rate_day, 'week' => $b->rate_week, 'month' => $b->rate_month],
            'rental_amount' => $b->rental_amount, 'deposit_amount' => $b->deposit_amount, 'charges_note' => $b->charges_note,
            'deposit_received' => $b->deposit_received, 'deposit_returned' => $b->deposit_returned,
            'decline_reason' => $b->decline_reason, 'cancelled_by' => $b->cancelled_by,
            'expires_at' => $b->expires_at?->utc()->toIso8601ZuluString(), 'created_at' => $b->created_at->utc()->toIso8601ZuluString(),
        ];
        if ($b->relationLoaded('records')) {
            $out['units'] = $b->blocks->sortBy(fn ($bl) => $bl->unit->code)->map(fn ($bl) => $bl->unit->code)->unique()->values()->all();
            $out['records'] = $b->records->map(fn (RentalRecord $r) => $this->record($r))->values()->all();
            $out['charges'] = $b->charges->sortBy('created_at')->map(fn (RentalCharge $c) => $this->charge($c))->values()->all();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function record(RentalRecord $r): array
    {
        return ['kind' => $r->kind, 'units' => $r->unit_codes, 'condition_note' => $r->condition_note, 'accessories' => $r->accessories,
            'meter_reading' => $r->meter_reading, 'fuel_level' => $r->fuel_level, 'recorded_at' => $r->created_at->utc()->toIso8601ZuluString(),
            'customer_ack_at' => $r->customer_ack_at?->utc()->toIso8601ZuluString(), 'customer_note' => $r->customer_note];
    }

    /** @return array<string, mixed> */
    public function charge(RentalCharge $c): array
    {
        return ['id' => $c->id, 'kind' => $c->kind, 'description' => $c->description, 'amount' => $c->amount, 'status' => $c->status, 'customer_note' => $c->customer_note];
    }

    /** @return array<string, mixed> */
    public function message(RentalMessage $m, string $viewerActorId): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $viewerActorId, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => $m->read_at !== null];
    }
}
