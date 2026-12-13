<?php

namespace App\Domain\Rentals\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Rentals\Models\RentalBlock;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalCharge;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Models\RentalMessage;
use App\Domain\Rentals\Models\RentalRecord;
use App\Domain\Rentals\Models\RentalUnit;
use App\Domain\Rentals\Models\RentalUnitLog;
use App\Domain\Rentals\Support\RentalPricing;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Equipment rental (IW-091, FR-REN-01…08).
 *  Provider: items with rates and disclosed charges, physical units (private serials), manual / maintenance blocks.
 *  Customer: request dates and quantity, sees the price and deposit before sending.
 *  Provider accepts (units reserved atomically — the database refuses overlapping days per unit), declines or proposes
 *  other dates; unanswered requests expire. Handover and return are recorded with condition notes; extra charges are
 *  itemised and the customer accepts or disputes each one. A returned unit is rentable again only after a check.
 *  The platform never takes payment or holds deposits for rentals; deposits are only recorded.
 */
class RentalService
{
    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ public

    /** Items anyone can see: published, not hidden, provider verified for rentals and not suspended. */
    public function listed(): Builder
    {
        return RentalItem::query()->where('published', true)->whereNull('hidden_at')
            ->whereHas('actor', fn ($a) => $a->where('status', Actor::STATUS_ACTIVE)
                ->whereHas('roles', fn ($r) => $r->where('role', Role::ToolRentalProvider->value)->where('status', ActorRole::STATUS_ACTIVE)));
    }

    /** @param array{category?: ?string, district?: ?string, q?: ?string} $f */
    public function search(array $f): Builder
    {
        $query = $this->listed()->with(['category.parent']);
        if (($f['category'] ?? null) !== null) {
            $code = $f['category'];
            $query->whereHas('category', fn ($c) => $c->where('code', $code)->orWhereHas('parent', fn ($p) => $p->where('code', $code)));
        }
        if (($f['district'] ?? null) !== null) {
            $query->where('district', $f['district']);
        }
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 60)).'%';
            $query->where(fn ($w) => $w->where('title', 'ilike', $like)->orWhere('brand', 'ilike', $like)->orWhere('model', 'ilike', $like));
        }

        return $query->orderByDesc('updated_at');
    }

    public function publicItem(string $id): RentalItem
    {
        return $this->listed()->with('category')->find($id) ?? throw new DomainException('not_found', 404);
    }

    /** Units free on every day of the range: available, and no live block overlapping it. */
    public function freeUnits(RentalItem $item, Carbon $start, Carbon $end): Builder
    {
        return RentalUnit::query()->where('item_id', $item->id)->where('status', 'available')
            ->whereDoesntHave('blocks', fn ($b) => $b->whereNull('released_at')->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString()));
    }

    /** @return array{days: int, unit_amount: string, rental_amount: string, deposit_amount: ?string} */
    public function price(RentalItem $item, Carbon $start, Carbon $end, int $quantity): array
    {
        $this->checkDates($item, $start, $end);
        $days = RentalPricing::days($start, $end);
        $unit = RentalPricing::unitCents($days, Money::toCents((string) $item->rate_day),
            $item->rate_week === null ? null : Money::toCents((string) $item->rate_week), $item->rate_month === null ? null : Money::toCents((string) $item->rate_month));

        return ['days' => $days, 'unit_amount' => Money::fromCents($unit), 'rental_amount' => Money::fromCents($unit * $quantity),
            'deposit_amount' => $item->deposit === null ? null : Money::fromCents(Money::toCents((string) $item->deposit) * $quantity)];
    }

    // ------------------------------------------------------------------ provider: items, units, calendar

    /** @param array<string, mixed> $data */
    public function saveItem(User $user, Actor $actor, ?string $itemId, array $data): RentalItem
    {
        $this->rentalProvider($user, $actor, OrgAbility::EditProfile, false);
        $category = Category::query()->where('code', $data['category'])->where('level', 'leaf')->where('enabled', true)->where('module', 'rental')->first()
            ?? throw new DomainException('rentals.invalid_category', 422);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district']])) {
            throw new DomainException('rentals.invalid_district', 422);
        }
        $money = fn (string $k) => ($data[$k] ?? null) === null || $data[$k] === '' ? null : Money::fromCents(Money::toCents((string) $data[$k]));
        $item = $itemId === null ? new RentalItem : $this->ownItem($actor, $itemId);
        $item->forceFill([
            'actor_id' => $actor->id, 'category_id' => $category->id,
            'title' => trim((string) $data['title']), 'description' => trim((string) $data['description']), 'source_locale' => $data['source_locale'] ?? app()->getLocale(),
            'brand' => $this->nullable($data['brand'] ?? null), 'model' => $this->nullable($data['model'] ?? null), 'specs' => $this->nullable($data['specs'] ?? null),
            'condition' => $data['condition'] ?? 'good', 'district' => $data['district'], 'area' => $this->nullable($data['area'] ?? null),
            'delivery' => (bool) ($data['delivery'] ?? false), 'operator' => $data['operator'] ?? 'none',
            'rate_day' => $money('rate_day'), 'rate_week' => $money('rate_week'), 'rate_month' => $money('rate_month'), 'rate_hour' => $money('rate_hour'),
            'deposit' => $money('deposit'), 'charges_note' => $this->nullable($data['charges_note'] ?? null), 'min_days' => (int) ($data['min_days'] ?? 1),
        ] + ($itemId === null ? ['published' => false] : []))->save();
        $this->audit->record($itemId === null ? 'rental_item.created' : 'rental_item.updated', $user, $item, ['category' => $category->code]);

        return $item->load('category', 'units');
    }

    public function publish(User $user, Actor $actor, string $itemId, bool $on): RentalItem
    {
        $this->rentalProvider($user, $actor, OrgAbility::EditProfile, $on);
        $item = $this->ownItem($actor, $itemId);
        if ($on && $item->units()->where('status', '!=', 'retired')->doesntExist()) {
            throw new DomainException('rentals.no_units', 409);
        }
        $item->forceFill(['published' => $on])->save();
        $this->audit->record($on ? 'rental_item.published' : 'rental_item.unpublished', $user, $item, []);

        return $item->load('category', 'units');
    }

    /** @return Collection<int, RentalItem> */
    public function myItems(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return RentalItem::query()->with(['category', 'units'])->where('actor_id', $actor->id)->latest()->limit(200)->get();
    }

    public function myItem(User $user, Actor $actor, string $itemId): RentalItem
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return $this->ownItem($actor, $itemId)->load(['category', 'units.blocks' => fn ($b) => $b->whereNull('released_at')->where('end_date', '>=', today('Asia/Colombo')->toDateString())->orderBy('start_date')]);
    }

    /** @param array{code: string, serial?: ?string, condition_note?: ?string} $data */
    public function addUnit(User $user, Actor $actor, string $itemId, array $data): RentalUnit
    {
        $this->rentalProvider($user, $actor, OrgAbility::EditProfile, false);
        $item = $this->ownItem($actor, $itemId);
        if ($item->units()->count() >= 200) {
            throw new DomainException('rentals.too_many_units', 409);
        }
        if ($item->units()->where('code', trim($data['code']))->exists()) {
            throw new DomainException('rentals.unit_code_taken', 409);
        }
        $u = new RentalUnit;
        $u->forceFill(['item_id' => $item->id, 'code' => trim($data['code']), 'serial' => $this->nullable($data['serial'] ?? null),
            'condition_note' => $this->nullable($data['condition_note'] ?? null), 'status' => 'available'])->save();
        $this->log($user, $u, 'status', 'Added');

        return $u;
    }

    /** Change a unit's status or notes. A returned unit becomes rentable again only through clearUnit(). */
    public function updateUnit(User $user, Actor $actor, string $unitId, array $data): RentalUnit
    {
        $this->rentalProvider($user, $actor, OrgAbility::EditProfile, false);

        return DB::transaction(function () use ($user, $actor, $unitId, $data) {
            $u = $this->ownUnit($actor, $unitId, true);
            if (array_key_exists('status', $data) && $data['status'] !== $u->status) {
                $to = $data['status'];
                if ($to === 'available' || $u->status === 'retired') {
                    throw new DomainException('rentals.unit_needs_check', 409);
                }
                if (in_array($to, ['maintenance', 'retired'], true) && $this->liveBookingBlocks($u)->exists()) {
                    throw new DomainException('rentals.unit_booked', 409);
                }
                $this->log($user, $u, 'status', $u->status.' → '.$to);
                $u->status = $to;
            }
            foreach (['serial', 'condition_note'] as $k) {
                if (array_key_exists($k, $data)) {
                    $u->{$k} = $this->nullable($data[$k]);
                }
            }
            $u->save();

            return $u;
        });
    }

    /** Safety/condition check done: the unit can be rented again (FR-REN-08). */
    public function clearUnit(User $user, Actor $actor, string $unitId, string $note): RentalUnit
    {
        $this->rentalProvider($user, $actor, OrgAbility::UpdateDeliveries, false);

        return DB::transaction(function () use ($user, $actor, $unitId, $note) {
            $u = $this->ownUnit($actor, $unitId, true);
            if (! in_array($u->status, ['needs_check', 'maintenance'], true)) {
                throw new DomainException('rentals.unit_not_waiting', 409);
            }
            $this->log($user, $u, 'check', trim($note));
            $u->forceFill(['status' => 'available'])->save();

            return $u;
        });
    }

    public function logMaintenance(User $user, Actor $actor, string $unitId, string $kind, string $note): RentalUnitLog
    {
        $this->rentalProvider($user, $actor, OrgAbility::UpdateDeliveries, false);

        return $this->log($user, $this->ownUnit($actor, $unitId), $kind, trim($note));
    }

    /** @return Collection<int, RentalUnitLog> */
    public function unitLogs(User $user, Actor $actor, string $unitId): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return RentalUnitLog::query()->where('unit_id', $this->ownUnit($actor, $unitId)->id)->latest('created_at')->limit(200)->get();
    }

    public function blockUnit(User $user, Actor $actor, string $unitId, string $kind, Carbon $start, Carbon $end, ?string $note): RentalBlock
    {
        $this->rentalProvider($user, $actor, OrgAbility::EditProfile, false);
        if (! in_array($kind, ['manual', 'maintenance'], true) || $start->gt($end) || $end->diffInDays($start, true) > 366) {
            throw new DomainException('rentals.invalid_dates', 422);
        }
        $u = $this->ownUnit($actor, $unitId);

        $b = (new RentalBlock)->forceFill(['unit_id' => $u->id, 'kind' => $kind, 'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(), 'note' => $this->nullable($note)]);
        $this->insertBlocks(fn () => $b->save(), 'rentals.dates_taken');

        return $b;
    }

    public function releaseBlock(User $user, Actor $actor, string $blockId): void
    {
        $this->rentalProvider($user, $actor, OrgAbility::EditProfile, false);
        $b = RentalBlock::query()->whereNull('released_at')->whereIn('kind', ['manual', 'maintenance'])
            ->whereHas('unit.item', fn ($i) => $i->where('actor_id', $actor->id))->find($blockId) ?? throw new DomainException('not_found', 404);
        $b->forceFill(['released_at' => now()])->save();
    }

    // ------------------------------------------------------------------ customer

    /** @param array<string, mixed> $data */
    public function request(User $user, Actor $actor, string $itemId, array $data): RentalBooking
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        $item = $this->publicItem($itemId);
        if ($item->actor_id === $actor->id) {
            throw new DomainException('rentals.own_item', 409);
        }
        SafetyService::guard($actor->id, $item->actor_id);
        if (! isset(SriLankaGeo::DISTRICTS[$data['site_district']])) {
            throw new DomainException('rentals.invalid_district', 422);
        }
        if (($data['delivery'] ?? false) && ! $item->delivery) {
            throw new DomainException('rentals.no_delivery', 422);
        }
        $start = Carbon::parse($data['start_date'], 'Asia/Colombo')->startOfDay();
        $end = Carbon::parse($data['end_date'], 'Asia/Colombo')->startOfDay();
        $qty = (int) $data['quantity'];
        $price = $this->price($item, $start, $end, $qty);
        if ($this->freeUnits($item, $start, $end)->count() < $qty) {
            throw new DomainException('rentals.not_available', 409);
        }

        return DB::transaction(function () use ($user, $actor, $item, $data, $start, $end, $qty, $price) {
            Actor::query()->whereKey($actor->id)->lockForUpdate()->first();
            $open = RentalBooking::query()->where('customer_actor_id', $actor->id)->whereIn('status', ['requested', 'proposed'])->count();
            if ($open >= (int) $this->setting('rental.max_open_bookings')) {
                throw new DomainException('rentals.too_many_open', 409);
            }
            $b = new RentalBooking;
            $b->forceFill([
                'number' => 'RNT-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)),
                'item_id' => $item->id, 'provider_actor_id' => $item->actor_id, 'customer_actor_id' => $actor->id, 'created_by_user_id' => $user->id,
                'quantity' => $qty, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'delivery' => (bool) ($data['delivery'] ?? false), 'with_operator' => $item->operator === 'required' || ($item->operator === 'optional' && (bool) ($data['with_operator'] ?? false)),
                'site_district' => $data['site_district'], 'site_area' => $this->nullable($data['site_area'] ?? null),
                'purpose' => trim((string) $data['purpose']), 'site_access' => $this->nullable($data['site_access'] ?? null),
                'rate_day' => $item->rate_day, 'rate_week' => $item->rate_week, 'rate_month' => $item->rate_month,
                'rental_amount' => $price['rental_amount'], 'deposit_amount' => $price['deposit_amount'], 'charges_note' => $item->charges_note,
                'status' => 'requested', 'expires_at' => now()->addHours((int) $this->setting('rental.response_hours')),
            ])->save();
            $this->audit->record('rental.requested', $user, $b, ['item' => $item->id, 'quantity' => $qty, 'days' => $price['days']]);
            $this->notifications->notify($item->actor_id, 'rental_request', $this->label($b, $item));

            return $b;
        });
    }

    public function acceptProposal(User $user, Actor $actor, string $id): RentalBooking
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);

        return DB::transaction(function () use ($user, $actor, $id) {
            $b = $this->locked($id, customer: $actor);
            if ($b->status !== 'proposed' || $b->expires_at->isPast()) {
                throw new DomainException('rentals.not_proposed', 409);
            }
            if (Carbon::parse($b->proposed_start)->lt(today('Asia/Colombo'))) {
                throw new DomainException('rentals.invalid_dates', 422);
            }
            $item = RentalItem::query()->lockForUpdate()->find($b->item_id);
            $price = $this->snapshotPrice($b, Carbon::parse($b->proposed_start), Carbon::parse($b->proposed_end));
            $b->forceFill(['start_date' => $b->proposed_start, 'end_date' => $b->proposed_end, 'proposed_start' => null, 'proposed_end' => null] + $price);
            $this->allocate($b, $item);
            $b->forceFill(['status' => 'confirmed', 'confirmed_at' => now(), 'expires_at' => null])->save();
            $this->audit->record('rental.proposal_accepted', $user, $b, []);
            $this->notifications->notify($b->provider_actor_id, 'rental_update', $this->label($b, $item));

            return $b;
        });
    }

    public function cancel(User $user, Actor $actor, string $id, ?string $reason): RentalBooking
    {
        return DB::transaction(function () use ($user, $actor, $id, $reason) {
            $b = $this->locked($id, participant: $actor);
            $side = $b->customer_actor_id === $actor->id ? 'customer' : 'provider';
            $this->access->authorize($user, $actor, $side === 'customer' ? OrgAbility::PostRequests : OrgAbility::SubmitQuotes);
            $allowed = $side === 'customer' ? ['requested', 'proposed', 'confirmed'] : ['confirmed'];
            if (! in_array($b->status, $allowed, true)) {
                throw new DomainException('rentals.not_cancellable', 409);
            }
            $this->releaseBookingBlocks($b);
            $b->forceFill(['status' => 'cancelled', 'cancelled_by' => $side, 'decline_reason' => $this->nullable($reason), 'expires_at' => null])->save();
            $this->audit->record('rental.cancelled', $user, $b, ['by' => $side]);
            $this->notifications->notify($side === 'customer' ? $b->provider_actor_id : $b->customer_actor_id, 'rental_update', $this->label($b));

            return $b;
        });
    }

    public function acknowledge(User $user, Actor $actor, string $id, ?string $note): RentalRecord
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);

        return DB::transaction(function () use ($actor, $id, $note) {
            $b = $this->locked($id, customer: $actor);
            $r = RentalRecord::query()->where('booking_id', $b->id)->where('kind', 'handover')->first() ?? throw new DomainException('rentals.not_handed_over', 409);
            if ($r->customer_ack_at === null) {
                $r->forceFill(['customer_ack_at' => now(), 'customer_note' => $this->nullable($note)])->save();
                $b->forceFill(['acknowledged_at' => now()])->save();
                $this->notifications->notify($b->provider_actor_id, 'rental_update', $this->label($b));
            }

            return $r;
        });
    }

    public function requestExtension(User $user, Actor $actor, string $id, Carbon $newEnd): RentalBooking
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);

        return DB::transaction(function () use ($user, $actor, $id, $newEnd) {
            $b = $this->locked($id, customer: $actor);
            if ($b->status !== 'active' || $b->extension_end !== null) {
                throw new DomainException('rentals.not_extendable', 409);
            }
            if ($newEnd->lte($b->end_date) || RentalPricing::days($b->start_date, $newEnd) > (int) $this->setting('rental.max_days')) {
                throw new DomainException('rentals.invalid_dates', 422);
            }
            $b->forceFill(['extension_end' => $newEnd->toDateString()])->save();
            $this->audit->record('rental.extension_requested', $user, $b, ['end' => $newEnd->toDateString()]);
            $this->notifications->notify($b->provider_actor_id, 'rental_update', $this->label($b));

            return $b;
        });
    }

    public function answerCharge(User $user, Actor $actor, string $chargeId, bool $accept, ?string $note): RentalCharge
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $chargeId, $accept, $note) {
            $c = RentalCharge::query()->lockForUpdate()->find($chargeId) ?? throw new DomainException('not_found', 404);
            $b = $this->locked($c->booking_id, customer: $actor);
            if ($c->status !== 'proposed') {
                throw new DomainException('rentals.charge_answered', 409);
            }
            if (! $accept && trim((string) $note) === '') {
                throw new DomainException('rentals.dispute_reason_required', 422);
            }
            $c->forceFill(['status' => $accept ? 'accepted' : 'disputed', 'customer_note' => $this->nullable($note)])->save();
            $this->audit->record($accept ? 'rental.charge_accepted' : 'rental.charge_disputed', $user, $c, ['booking' => $b->number, 'amount' => $c->amount]);
            $this->notifications->notify($b->provider_actor_id, 'rental_update', $this->label($b));

            return $c;
        });
    }

    // ------------------------------------------------------------------ provider: decisions, handover, return

    public function accept(User $user, Actor $actor, string $id): RentalBooking
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, true);

        return DB::transaction(function () use ($user, $actor, $id) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'requested' || $b->expires_at->isPast()) {
                throw new DomainException('rentals.not_requested', 409);
            }
            $item = RentalItem::query()->lockForUpdate()->find($b->item_id);
            $this->allocate($b, $item);
            $b->forceFill(['status' => 'confirmed', 'confirmed_at' => now(), 'expires_at' => null])->save();
            $this->audit->record('rental.confirmed', $user, $b, []);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b, $item));

            return $b;
        });
    }

    public function decline(User $user, Actor $actor, string $id, ?string $reason): RentalBooking
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, false);

        return DB::transaction(function () use ($user, $actor, $id, $reason) {
            $b = $this->locked($id, provider: $actor);
            if (! in_array($b->status, ['requested', 'proposed'], true)) {
                throw new DomainException('rentals.not_requested', 409);
            }
            $b->forceFill(['status' => 'declined', 'decline_reason' => $this->nullable($reason), 'expires_at' => null])->save();
            $this->audit->record('rental.declined', $user, $b, []);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b));

            return $b;
        });
    }

    public function propose(User $user, Actor $actor, string $id, Carbon $start, Carbon $end): RentalBooking
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, true);

        return DB::transaction(function () use ($user, $actor, $id, $start, $end) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'requested' || $b->expires_at->isPast()) {
                throw new DomainException('rentals.not_requested', 409);
            }
            $item = RentalItem::query()->find($b->item_id);
            $this->checkDates($item, $start, $end);
            if ($start->toDateString() === $b->start_date->toDateString() && $end->toDateString() === $b->end_date->toDateString()) {
                throw new DomainException('rentals.invalid_dates', 422);
            }
            $b->forceFill(['status' => 'proposed', 'proposed_start' => $start->toDateString(), 'proposed_end' => $end->toDateString(),
                'expires_at' => now()->addHours((int) $this->setting('rental.response_hours'))])->save();
            $this->audit->record('rental.proposed', $user, $b, ['start' => $start->toDateString(), 'end' => $end->toDateString()]);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b, $item));

            return $b;
        });
    }

    /** @param array<string, mixed> $data */
    public function handover(User $user, Actor $actor, string $id, array $data): RentalRecord
    {
        $this->rentalProvider($user, $actor, OrgAbility::UpdateDeliveries, true);

        return DB::transaction(function () use ($user, $actor, $id, $data) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'confirmed') {
                throw new DomainException('rentals.not_confirmed', 409);
            }
            if ($b->start_date->toDateString() > today('Asia/Colombo')->addDay()->toDateString()) {
                throw new DomainException('rentals.too_early', 409);
            }
            $r = $this->record($user, $b, 'handover', $data);
            $deposit = ($data['deposit_received'] ?? null) === null || $data['deposit_received'] === '' ? null : Money::fromCents(Money::toCents((string) $data['deposit_received']));
            $b->forceFill(['status' => 'active', 'handed_over_at' => now(), 'deposit_received' => $deposit])->save();
            $this->audit->record('rental.handed_over', $user, $b, ['units' => $r->unit_codes]);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b));

            return $r;
        });
    }

    public function decideExtension(User $user, Actor $actor, string $id, bool $approve): RentalBooking
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, $approve);

        return DB::transaction(function () use ($user, $actor, $id, $approve) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'active' || $b->extension_end === null) {
                throw new DomainException('rentals.not_extendable', 409);
            }
            if ($approve) {
                $newEnd = $b->extension_end->toDateString();
                $blocks = RentalBlock::query()->where('booking_id', $b->id)->whereNull('released_at')->get();
                $this->insertBlocks(function () use ($blocks, $newEnd) {
                    foreach ($blocks as $bl) {
                        $bl->forceFill(['end_date' => $newEnd])->save();
                    }
                }, 'rentals.extension_not_available');
                $b->forceFill(['end_date' => $newEnd] + $this->snapshotPrice($b, $b->start_date, Carbon::parse($newEnd)));
            }
            $b->forceFill(['extension_end' => null])->save();
            $this->audit->record($approve ? 'rental.extended' : 'rental.extension_declined', $user, $b, []);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b));

            return $b;
        });
    }

    /** @param array<string, mixed> $data */
    public function returned(User $user, Actor $actor, string $id, array $data): RentalRecord
    {
        $this->rentalProvider($user, $actor, OrgAbility::UpdateDeliveries, false);

        return DB::transaction(function () use ($user, $actor, $id, $data) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'active') {
                throw new DomainException('rentals.not_active', 409);
            }
            $r = $this->record($user, $b, 'return', $data);
            // Returned units wait for a safety/condition check before they can be rented again (FR-REN-08).
            $unitIds = RentalBlock::query()->where('booking_id', $b->id)->whereNull('released_at')->pluck('unit_id')->all();
            RentalUnit::query()->whereIn('id', $unitIds)->where('status', 'available')->update(['status' => 'needs_check', 'updated_at' => now()]);
            $this->releaseBookingBlocks($b);
            $b->forceFill(['status' => 'returned', 'returned_at' => now(), 'extension_end' => null])->save();
            $this->audit->record('rental.returned', $user, $b, ['units' => $r->unit_codes]);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b));

            return $r;
        });
    }

    /** @param array{kind: string, description: string, amount: string} $data */
    public function addCharge(User $user, Actor $actor, string $id, array $data): RentalCharge
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, false);

        return DB::transaction(function () use ($user, $actor, $id, $data) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'returned') {
                throw new DomainException('rentals.not_returned', 409);
            }
            if (RentalCharge::query()->where('booking_id', $b->id)->count() >= 20) {
                throw new DomainException('rentals.too_many_charges', 409);
            }
            $c = new RentalCharge;
            $c->forceFill(['booking_id' => $b->id, 'kind' => $data['kind'], 'description' => trim($data['description']),
                'amount' => Money::fromCents(Money::toCents((string) $data['amount'])), 'status' => 'proposed'])->save();
            $this->audit->record('rental.charge_added', $user, $c, ['booking' => $b->number, 'kind' => $c->kind, 'amount' => $c->amount]);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b));

            return $c;
        });
    }

    public function withdrawCharge(User $user, Actor $actor, string $chargeId): RentalCharge
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, false);

        return DB::transaction(function () use ($user, $actor, $chargeId) {
            $c = RentalCharge::query()->lockForUpdate()->find($chargeId) ?? throw new DomainException('not_found', 404);
            $b = $this->locked($c->booking_id, provider: $actor);
            if (! in_array($c->status, ['proposed', 'disputed'], true) || $b->status !== 'returned') {
                throw new DomainException('rentals.charge_answered', 409);
            }
            $c->forceFill(['status' => 'withdrawn'])->save();
            $this->audit->record('rental.charge_withdrawn', $user, $c, ['booking' => $b->number]);

            return $c;
        });
    }

    /** Close the rental. Deposits are only recorded: the provider states what was returned (never automatically kept). */
    public function complete(User $user, Actor $actor, string $id, ?string $depositReturned): RentalBooking
    {
        $this->rentalProvider($user, $actor, OrgAbility::SubmitQuotes, false);

        return DB::transaction(function () use ($user, $actor, $id, $depositReturned) {
            $b = $this->locked($id, provider: $actor);
            if ($b->status !== 'returned') {
                throw new DomainException('rentals.not_returned', 409);
            }
            if (RentalCharge::query()->where('booking_id', $b->id)->where('status', 'proposed')->exists()) {
                throw new DomainException('rentals.charges_open', 409);
            }
            $returned = $depositReturned === null || $depositReturned === '' ? null : Money::fromCents(Money::toCents($depositReturned));
            if ($b->deposit_received !== null && $returned === null) {
                throw new DomainException('rentals.deposit_return_required', 422);
            }
            if ($returned !== null && ($b->deposit_received === null || Money::toCents($returned) > Money::toCents((string) $b->deposit_received))) {
                throw new DomainException('rentals.deposit_too_high', 422);
            }
            $b->forceFill(['status' => 'completed', 'completed_at' => now(), 'deposit_returned' => $returned])->save();
            $this->audit->record('rental.completed', $user, $b, ['deposit_received' => $b->deposit_received, 'deposit_returned' => $returned]);
            $this->notifications->notify($b->customer_actor_id, 'rental_update', $this->label($b));

            return $b;
        });
    }

    // ------------------------------------------------------------------ both sides

    /** @return Collection<int, RentalBooking> */
    public function bookings(User $user, Actor $actor, string $side): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return RentalBooking::query()->with('item')->where($side === 'provider' ? 'provider_actor_id' : 'customer_actor_id', $actor->id)
            ->latest()->limit(200)->get();
    }

    public function booking(User $user, Actor $actor, string $id): RentalBooking
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $b = RentalBooking::query()->with(['item.category', 'records', 'charges', 'blocks.unit'])->find($id);
        if ($b === null || ! in_array($actor->id, [$b->customer_actor_id, $b->provider_actor_id], true)) {
            throw new DomainException('not_found', 404);
        }

        return $b;
    }

    /** @return Collection<int, RentalMessage> */
    public function messages(User $user, Actor $actor, string $id): Collection
    {
        $b = $this->booking($user, $actor, $id);
        RentalMessage::query()->where('booking_id', $b->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

        return RentalMessage::query()->where('booking_id', $b->id)->orderBy('created_at')->limit(500)->get();
    }

    public function send(User $user, Actor $actor, string $id, string $body): RentalMessage
    {
        $b = $this->booking($user, $actor, $id);
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity);
        if (in_array($b->status, ['declined', 'cancelled', 'expired', 'completed'], true) && $b->updated_at->lt(now()->subDays(30))) {
            throw new DomainException('messages.closed', 409);
        }
        SafetyService::guard($actor->id, $actor->id === $b->provider_actor_id ? $b->customer_actor_id : $b->provider_actor_id);
        $m = new RentalMessage;
        $m->forceFill(['booking_id' => $b->id, 'sender_actor_id' => $actor->id, 'sender_user_id' => $user->id, 'body' => trim($body)])->save();
        $other = $actor->id === $b->provider_actor_id ? $b->customer_actor_id : $b->provider_actor_id;
        $this->notifications->notify($other, 'rental_message', $this->label($b), 'r:'.$b->id);

        return $m;
    }

    // ------------------------------------------------------------------ staff and housekeeping

    public function hideItem(StaffUser $staff, string $itemId, ?string $reason): RentalItem
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $item = RentalItem::query()->find($itemId) ?? throw new DomainException('not_found', 404);
        $hide = $reason !== null && trim($reason) !== '';
        $item->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_reason' => $hide ? trim($reason) : null])->save();
        $this->audit->record($hide ? 'rental_item.hidden' : 'rental_item.unhidden', $staff, $item, []);

        return $item;
    }

    /** Unanswered requests/proposals expire; confirmed bookings never handed over by their last day release their units. */
    public function expire(): int
    {
        $n = RentalBooking::query()->whereIn('status', ['requested', 'proposed'])->where('expires_at', '<=', now())->update(['status' => 'expired', 'expires_at' => null, 'updated_at' => now()]);
        $stale = RentalBooking::query()->where('status', 'confirmed')->where('end_date', '<', today('Asia/Colombo')->toDateString())->pluck('id');
        foreach ($stale as $id) {
            DB::transaction(function () use ($id, &$n) {
                $b = RentalBooking::query()->lockForUpdate()->find($id);
                if ($b?->status === 'confirmed') {
                    $this->releaseBookingBlocks($b);
                    $b->forceFill(['status' => 'expired'])->save();
                    $n++;
                }
            });
        }

        return $n;
    }

    // ------------------------------------------------------------------ internals

    private function rentalProvider(User $user, Actor $actor, OrgAbility $ability, bool $needsVerified): void
    {
        $this->access->authorize($user, $actor, $ability);
        $role = $actor->roles()->where('role', Role::ToolRentalProvider->value)->first();
        if ($role === null || ! in_array($role->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true)) {
            throw new DomainException('rentals.not_provider', 403);
        }
        if ($needsVerified && $role->status !== ActorRole::STATUS_ACTIVE) {
            throw new DomainException('rentals.not_verified', 403);
        }
    }

    private function ownItem(Actor $actor, string $id): RentalItem
    {
        return RentalItem::query()->where('actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    private function ownUnit(Actor $actor, string $id, bool $lock = false): RentalUnit
    {
        $q = RentalUnit::query()->whereHas('item', fn ($i) => $i->where('actor_id', $actor->id));

        return ($lock ? $q->lockForUpdate() : $q)->find($id) ?? throw new DomainException('not_found', 404);
    }

    private function locked(string $id, ?Actor $customer = null, ?Actor $provider = null, ?Actor $participant = null): RentalBooking
    {
        $b = RentalBooking::query()->lockForUpdate()->find($id);
        $ok = $b !== null && match (true) {
            $customer !== null => $b->customer_actor_id === $customer->id,
            $provider !== null => $b->provider_actor_id === $provider->id,
            default => in_array($participant?->id, [$b->customer_actor_id, $b->provider_actor_id], true),
        };

        return $ok ? $b : throw new DomainException('not_found', 404);
    }

    private function checkDates(RentalItem $item, Carbon $start, Carbon $end): void
    {
        $today = today('Asia/Colombo');
        if ($start->lt($today) || $start->gt($end) || $start->gt($today->copy()->addYear())) {
            throw new DomainException('rentals.invalid_dates', 422);
        }
        $days = RentalPricing::days($start, $end);
        if ($days < $item->min_days || $days > (int) $this->setting('rental.max_days')) {
            throw new DomainException('rentals.invalid_length', 422);
        }
    }

    /** @return array{rental_amount: string, deposit_amount: ?string} */
    private function snapshotPrice(RentalBooking $b, Carbon $start, Carbon $end): array
    {
        $unit = RentalPricing::unitCents(RentalPricing::days($start, $end), Money::toCents((string) $b->rate_day),
            $b->rate_week === null ? null : Money::toCents((string) $b->rate_week), $b->rate_month === null ? null : Money::toCents((string) $b->rate_month));

        return ['rental_amount' => Money::fromCents($unit * $b->quantity), 'deposit_amount' => $b->deposit_amount];
    }

    /** Reserve free units for the booking's dates. The EXCLUDE constraint is the final guard against races. */
    private function allocate(RentalBooking $b, RentalItem $item): void
    {
        $start = Carbon::parse($b->start_date);
        $end = Carbon::parse($b->end_date);
        $units = $this->freeUnits($item, $start, $end)->orderBy('code')->limit($b->quantity)->lockForUpdate()->get();
        if ($units->count() < $b->quantity) {
            throw new DomainException('rentals.not_available', 409);
        }
        $this->insertBlocks(function () use ($units, $b, $start, $end) {
            foreach ($units as $u) {
                (new RentalBlock)->forceFill(['unit_id' => $u->id, 'booking_id' => $b->id, 'kind' => 'booking',
                    'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()])->save();
            }
        }, 'rentals.not_available');
    }

    /** Runs writes inside a savepoint and turns an overlap refusal by the database into a clear error. */
    private function insertBlocks(callable $write, string $error): mixed
    {
        try {
            return DB::transaction(fn () => $write());
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new DomainException($error, 409);
            }
            throw $e;
        }
    }

    private function liveBookingBlocks(RentalUnit $u): Builder
    {
        return RentalBlock::query()->where('unit_id', $u->id)->where('kind', 'booking')->whereNull('released_at')->where('end_date', '>=', today('Asia/Colombo')->toDateString());
    }

    private function releaseBookingBlocks(RentalBooking $b): void
    {
        RentalBlock::query()->where('booking_id', $b->id)->whereNull('released_at')->update(['released_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string, mixed> $data */
    private function record(User $user, RentalBooking $b, string $kind, array $data): RentalRecord
    {
        $codes = RentalBlock::query()->where('booking_id', $b->id)->whereNull('released_at')->with('unit')->get()->pluck('unit.code')->sort()->values()->all();
        $r = new RentalRecord;
        $r->forceFill(['booking_id' => $b->id, 'kind' => $kind, 'unit_codes' => $codes, 'condition_note' => trim((string) $data['condition_note']),
            'accessories' => $this->nullable($data['accessories'] ?? null), 'meter_reading' => $this->nullable($data['meter_reading'] ?? null),
            'fuel_level' => $this->nullable($data['fuel_level'] ?? null), 'recorded_by_user_id' => $user->id])->save();

        return $r;
    }

    private function log(User $user, RentalUnit $u, string $kind, string $note): RentalUnitLog
    {
        $l = new RentalUnitLog;
        $l->forceFill(['unit_id' => $u->id, 'kind' => $kind, 'note' => mb_substr($note, 0, 500), 'user_id' => $user->id, 'created_at' => now()])->save();

        return $l;
    }

    /** @return array<string, string> */
    private function label(RentalBooking $b, ?RentalItem $item = null): array
    {
        $item ??= RentalItem::query()->find($b->item_id);

        return ['booking_id' => $b->id, 'number' => $b->number, 'title' => mb_substr((string) $item?->title, 0, 80), 'status' => $b->status];
    }

    private function setting(string $key): mixed
    {
        return $this->config->effectiveValues()[$key];
    }

    private function nullable(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
