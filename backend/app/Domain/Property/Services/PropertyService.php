<?php

namespace App\Domain\Property\Services;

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
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyMessage;
use App\Domain\Property\Models\PropertyViewing;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Industrial property listings, part 1 (IW-080/081; WH-01…05, WH-07/08).
 *  Owner/agent (PROPERTY_PROVIDER): listings (RENT and/or LEASE), submit for review, reconfirm availability, occupancy,
 *  answer/decline inquiries, share the exact address with one seeker (consent logged), confirm/propose/decline viewings.
 *  Seeker: search published listings (approximate location only), favourites, inquiries, propose viewings, messages.
 *  Staff: approve / request changes / reject / pause listings. Ownership is never declared legally valid.
 *  Lease offers and leases are not here (WH-06, IW-090 — needs legal review).
 */
class PropertyService
{
    public const EDITABLE = ['draft', 'changes_requested', 'rejected', 'published', 'paused', 'expired', 'withdrawn'];

    /** Public point grid: 0.02° ≈ 2 km. */
    private const GRID = 0.02;

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ owner: listings

    /** @param array<string, mixed> $data */
    public function saveListing(User $user, Actor $actor, ?string $id, array $data): PropertyListing
    {
        $this->owner($user, $actor, OrgAbility::EditProfile, false);
        $category = Category::query()->where('code', $data['category'] ?? '')->where('module', 'property')->where('level', 'leaf')->where('enabled', true)->first()
            ?? throw new DomainException('property.invalid_category', 422);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district'] ?? ''])) {
            throw new DomainException('property.invalid_district', 422);
        }
        if (! ($data['for_rent'] ?? false) && ! ($data['for_lease'] ?? false)) {
            throw new DomainException('property.purpose_required', 422);
        }
        $period = $data['price_period'];
        if ($period !== 'negotiable' && ($this->nullable($data['rent'] ?? null) === null)) {
            throw new DomainException('property.rent_required', 422);
        }
        [$lat, $lng, $exact] = $this->point($data['lat'] ?? null, $data['lng'] ?? null);

        $fields = [
            'category_id' => $category->id, 'for_rent' => (bool) ($data['for_rent'] ?? false), 'for_lease' => (bool) ($data['for_lease'] ?? false),
            'lister' => $data['lister'] ?? 'owner', 'title' => trim($data['title']), 'description' => trim($data['description']),
            'source_locale' => $data['source_locale'] ?? 'en', 'district' => $data['district'], 'town' => trim($data['town']),
            'public_lat' => $lat, 'public_lng' => $lng, 'exact_point' => $exact, 'exact_address' => $this->nullable($data['exact_address'] ?? null),
            'floor_area' => $data['floor_area'], 'area_unit' => $data['area_unit'] ?? 'sqft', 'land_area' => $this->nullable($data['land_area'] ?? null),
            'land_unit' => $this->nullable($data['land_area'] ?? null) === null ? null : ($data['land_unit'] ?? 'perches'),
            'clear_height_m' => $this->nullable($data['clear_height_m'] ?? null), 'road_width_ft' => $this->nullable($data['road_width_ft'] ?? null),
            'truck_access' => (bool) ($data['truck_access'] ?? false), 'loading_docks' => (int) ($data['loading_docks'] ?? 0),
            'floor_capacity' => $this->nullable($data['floor_capacity'] ?? null), 'three_phase' => (bool) ($data['three_phase'] ?? false),
            'power_kva' => $this->nullable($data['power_kva'] ?? null), 'water' => (bool) ($data['water'] ?? false), 'security' => (bool) ($data['security'] ?? false),
            'fire_safety' => $this->nullable($data['fire_safety'] ?? null), 'parking' => (int) ($data['parking'] ?? 0), 'office' => (bool) ($data['office'] ?? false),
            'toilets' => (int) ($data['toilets'] ?? 0), 'condition' => $data['condition'] ?? 'good', 'permitted_uses' => $this->nullable($data['permitted_uses'] ?? null),
            'accessibility' => $this->nullable($data['accessibility'] ?? null), 'available_from' => $data['available_from'],
            'exclusive_viewings' => (bool) ($data['exclusive_viewings'] ?? true),
            'price_period' => $period, 'rent' => $period === 'negotiable' ? $this->nullable($data['rent'] ?? null) : $data['rent'],
            'deposit' => $this->nullable($data['deposit'] ?? null), 'advance' => $this->nullable($data['advance'] ?? null),
            'service_charge' => $this->nullable($data['service_charge'] ?? null), 'utilities' => $this->nullable($data['utilities'] ?? null),
            'taxes_note' => $this->nullable($data['taxes_note'] ?? null), 'min_lease_months' => $this->nullable($data['min_lease_months'] ?? null),
            'notice_days' => $this->nullable($data['notice_days'] ?? null), 'renewal_terms' => $this->nullable($data['renewal_terms'] ?? null),
        ];

        return DB::transaction(function () use ($user, $actor, $id, $fields) {
            if ($id === null) {
                $l = new PropertyListing;
                $l->forceFill($fields + ['actor_id' => $actor->id, 'number' => 'PRP-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'status' => 'draft'])->save();
                $this->audit->record('property.listing_created', $user, $l, ['number' => $l->number]);

                return $l;
            }
            $l = PropertyListing::query()->where('actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if (! in_array($l->status, self::EDITABLE, true)) {
                throw new DomainException('property.not_editable', 409);
            }
            $l->forceFill($fields);
            // A published or paused listing goes back to review when anything changes (WH-03); a paused-by-staff listing stays paused.
            if (in_array($l->status, ['published'], true) && $l->isDirty() && (bool) $this->setting('property.review_edits')) {
                $l->forceFill(['status' => 'submitted', 'submitted_at' => now()]);
            }
            $l->save();
            $this->audit->record('property.listing_updated', $user, $l, ['number' => $l->number, 'status' => $l->status]);

            return $l;
        });
    }

    /** @return Collection<int, PropertyListing> */
    public function myListings(User $user, Actor $actor): Collection
    {
        $this->owner($user, $actor, OrgAbility::ViewActivity, false);

        return PropertyListing::query()->where('actor_id', $actor->id)->withCount(['inquiries as open_inquiries' => fn ($q) => $q->whereIn('status', PropertyInquiry::OPEN)])
            ->latest()->get();
    }

    public function ownListing(User $user, Actor $actor, string $id): PropertyListing
    {
        $this->owner($user, $actor, OrgAbility::ViewActivity, false);

        return PropertyListing::query()->where('actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    /** Owner actions: submit | withdraw | reconfirm. */
    public function ownerAction(User $user, Actor $actor, string $id, string $action): PropertyListing
    {
        $this->owner($user, $actor, OrgAbility::EditProfile, $action === 'submit');

        return DB::transaction(function () use ($user, $actor, $id, $action) {
            $l = PropertyListing::query()->where('actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            match ($action) {
                'submit' => in_array($l->status, ['draft', 'changes_requested', 'withdrawn', 'expired'], true)
                    ? $l->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'staff_note' => null])
                    : throw new DomainException('property.wrong_status', 409),
                'withdraw' => in_array($l->status, ['draft', 'submitted', 'changes_requested', 'published', 'expired'], true)
                    ? $l->forceFill(['status' => 'withdrawn'])
                    : throw new DomainException('property.wrong_status', 409),
                'reconfirm' => $l->status === 'published'
                    ? $l->forceFill(['confirmed_at' => now(), 'expires_at' => now()->addDays((int) $this->setting('property.reconfirm_days')), 'reminded_at' => null])
                    : throw new DomainException('property.wrong_status', 409),
                default => throw new DomainException('not_found', 404),
            };
            $l->save();
            $this->audit->record('property.listing_'.$action, $user, $l, ['number' => $l->number]);

            return $l;
        });
    }

    public function setOccupancy(User $user, Actor $actor, string $id, string $occupancy): PropertyListing
    {
        $this->owner($user, $actor, OrgAbility::EditProfile, false);
        $l = PropertyListing::query()->where('actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
        $l->forceFill(['occupancy' => $occupancy])->save();
        $this->audit->record('property.occupancy', $user, $l, ['occupancy' => $occupancy]);

        return $l;
    }

    // ------------------------------------------------------------------ public search

    /** @param array<string, mixed> $f @return LengthAwarePaginator<int, PropertyListing> */
    public function search(array $f, int $perPage = 20): LengthAwarePaginator
    {
        $q = $this->visible();
        if (! empty($f['district'])) {
            $q->where('district', $f['district']);
        }
        if (! empty($f['town'])) {
            $q->where('town', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['town']).'%');
        }
        if (! empty($f['category'])) {
            $q->whereIn('category_id', Category::query()->where('module', 'property')->where('code', $f['category'])->select('id'));
        }
        if (($f['purpose'] ?? null) === 'rent') {
            $q->where('for_rent', true);
        } elseif (($f['purpose'] ?? null) === 'lease') {
            $q->where('for_lease', true);
        }
        if (! empty($f['min_area'])) {
            $q->where('floor_area', '>=', $f['min_area']);
        }
        if (! empty($f['max_area'])) {
            $q->where('floor_area', '<=', $f['max_area']);
        }
        if (! empty($f['max_rent']) && ! empty($f['period'])) {
            $q->where(fn (Builder $w) => $w->where('price_period', 'negotiable')->orWhere(fn (Builder $x) => $x->where('price_period', $f['period'])->where('rent', '<=', $f['max_rent'])));
        } elseif (! empty($f['period'])) {
            $q->whereIn('price_period', [$f['period'], 'negotiable']);
        }
        foreach (['three_phase', 'truck_access', 'water', 'security', 'office'] as $flag) {
            if (! empty($f[$flag])) {
                $q->where($flag, true);
            }
        }
        if (! empty($f['available_by'])) {
            $q->where('available_from', '<=', $f['available_by']);
        }
        if (! empty($f['verified'])) {
            $q->whereIn('actor_id', ActorRole::query()->where('role', Role::PropertyProvider->value)->where('status', ActorRole::STATUS_ACTIVE)->select('actor_id'));
        }
        if (! empty($f['published_after'])) {
            $q->where('published_at', '>', $f['published_after']);   // saved-search alerts only, never from user input
        }
        $distance = null;
        $args = [];
        if (isset($f['lat'], $f['lng'], $f['radius_km'])) {
            // Distance between public (coarsened) points, so results never reveal more than the public map does.
            $distance = '6371 * 2 * asin(sqrt(power(sin(radians(public_lat - ?) / 2), 2) + cos(radians(?)) * cos(radians(public_lat)) * power(sin(radians(public_lng - ?) / 2), 2)))';
            $args = [(float) $f['lat'], (float) $f['lat'], (float) $f['lng']];
            $q->whereNotNull('public_lat')->whereRaw($distance.' <= ?', [...$args, (float) $f['radius_km']]);
        }
        if (! empty($f['q'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['q']).'%';
            $q->where(fn (Builder $w) => $w->where('title', 'ilike', $term)->orWhere('description', 'ilike', $term)->orWhere('town', 'ilike', $term));
        }
        match ($f['sort'] ?? 'newest') {
            'distance' => $distance !== null ? $q->orderByRaw($distance, $args) : $q->orderByDesc('published_at'),
            'area' => $q->orderByDesc('floor_area'),
            'price' => $q->orderByRaw("CASE WHEN price_period = 'negotiable' THEN 1 ELSE 0 END")->orderBy('rent'),
            default => $q->orderByDesc('published_at'),
        };

        return $q->paginate($perPage);
    }

    public function publicListing(string $id): PropertyListing
    {
        return $this->visible()->find($id) ?? throw new DomainException('not_found', 404);
    }

    /** @return Collection<int, PropertyListing> */
    public function favorites(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return $this->visible()->whereIn('id', DB::table('property_favorites')->where('actor_id', $actor->id)->select('listing_id'))->get();
    }

    public function favorite(User $user, Actor $actor, string $id, bool $on): void
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        if ($on) {
            $this->publicListing($id);
            DB::table('property_favorites')->insertOrIgnore(['actor_id' => $actor->id, 'listing_id' => $id, 'created_at' => now()]);
        } else {
            DB::table('property_favorites')->where('actor_id', $actor->id)->where('listing_id', $id)->delete();
        }
    }

    // ------------------------------------------------------------------ seeker: inquiries and viewings

    /** @param array<string, mixed> $data */
    public function createInquiry(User $user, Actor $actor, string $listingId, array $data): PropertyInquiry
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests, true);
        $l = $this->publicListing($listingId);
        if ($l->actor_id === $actor->id) {
            throw new DomainException('property.own_listing', 409);
        }
        SafetyService::guard($actor->id, $l->actor_id);
        if (in_array($l->occupancy, ['leased', 'unavailable'], true)) {
            throw new DomainException('property.not_available', 409);
        }
        $purpose = $data['purpose'];
        if (($purpose === 'rent' && ! $l->for_rent) || ($purpose === 'lease' && ! $l->for_lease)) {
            throw new DomainException('property.purpose_not_offered', 422);
        }
        $open = PropertyInquiry::query()->where('seeker_actor_id', $actor->id)->whereIn('status', PropertyInquiry::OPEN)->count();
        if ($open >= (int) $this->setting('property.max_open_inquiries')) {
            throw new DomainException('property.too_many_open', 409);
        }
        try {
            $i = DB::transaction(function () use ($actor, $l, $data, $purpose) {
                $i = new PropertyInquiry;
                $i->forceFill([
                    'number' => 'PIQ-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'listing_id' => $l->id, 'seeker_actor_id' => $actor->id,
                    'purpose' => $purpose, 'area_needed' => $this->nullable($data['area_needed'] ?? null), 'move_in' => $this->nullable($data['move_in'] ?? null),
                    'duration_months' => $this->nullable($data['duration_months'] ?? null), 'budget' => $this->nullable($data['budget'] ?? null),
                    'intended_use' => trim($data['intended_use']), 'message' => $this->nullable($data['message'] ?? null),
                ])->save();

                return $i;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw new DomainException('property.inquiry_exists', 409);
            }
            throw $e;
        }
        $this->audit->record('property.inquiry_created', $user, $i, ['number' => $i->number, 'listing' => $l->number]);
        $this->notifications->notify($l->actor_id, 'property_inquiry', $this->label($l, $i));

        return $i;
    }

    /** @return Collection<int, PropertyInquiry> */
    public function myInquiries(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return PropertyInquiry::query()->with('listing')->where('seeker_actor_id', $actor->id)->latest()->get();
    }

    /** @return Collection<int, PropertyInquiry> */
    public function ownerInquiries(User $user, Actor $actor, ?string $listingId): Collection
    {
        $this->owner($user, $actor, OrgAbility::ViewActivity, false);

        return PropertyInquiry::query()->with('listing')
            ->whereIn('listing_id', PropertyListing::query()->where('actor_id', $actor->id)->when($listingId, fn ($q) => $q->whereKey($listingId))->select('id'))
            ->latest()->get();
    }

    /** @return array{0: PropertyInquiry, 1: string} the inquiry and the caller's side ('seeker' or 'owner') */
    public function inquiry(User $user, Actor $actor, string $id): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $i = PropertyInquiry::query()->with(['listing', 'viewings' => fn ($q) => $q->orderBy('starts_at')])->find($id);
        if ($i === null) {
            throw new DomainException('not_found', 404);
        }
        if ($i->seeker_actor_id === $actor->id) {
            return [$i, 'seeker'];
        }
        if ($i->listing->actor_id === $actor->id) {
            return [$i, 'owner'];
        }
        throw new DomainException('not_found', 404);
    }

    /** Owner: answer (message) | request_details (message) | decline (reason) | share_address. Seeker: close. */
    public function inquiryAction(User $user, Actor $actor, string $id, string $action, ?string $text): PropertyInquiry
    {
        [$i, $side] = $this->inquiry($user, $actor, $id);
        $ownerActions = ['answer', 'request_details', 'decline', 'share_address'];
        if (($side === 'owner') !== in_array($action, $ownerActions, true) || ($side === 'seeker' && $action !== 'close')) {
            throw new DomainException('auth.forbidden', 403);
        }
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::SubmitQuotes : OrgAbility::PostRequests, true);
        if (! in_array($i->status, PropertyInquiry::OPEN, true)) {
            throw new DomainException('property.not_open', 409);
        }
        $text = $this->nullable($text);
        if (in_array($action, ['answer', 'request_details', 'decline'], true) && $text === null) {
            throw new DomainException('property.text_required', 422);
        }

        return DB::transaction(function () use ($user, $actor, $i, $action, $text) {
            match ($action) {
                'answer', 'request_details' => $i->forceFill(['status' => $action === 'answer' ? 'answered' : 'details_requested']),
                'decline' => $i->forceFill(['status' => 'declined', 'decline_reason' => $text]),
                'share_address' => $i->forceFill(['address_shared_at' => $i->address_shared_at ?? now()]),
                default => $i->forceFill(['status' => 'closed']),
            };
            $i->save();
            if (in_array($action, ['answer', 'request_details'], true)) {
                $this->storeMessage($i, $actor, (string) $text);
            }
            if (in_array($action, ['decline', 'close'], true)) {
                PropertyViewing::query()->where('inquiry_id', $i->id)->whereIn('status', ['proposed', 'confirmed'])
                    ->update(['status' => 'cancelled', 'cancelled_by' => $action === 'close' ? 'seeker' : 'owner', 'updated_at' => now()]);
            }
            // Disclosure of the exact address is a consent event (WH-05): who, to whom, when.
            $this->audit->record('property.inquiry_'.$action, $user, $i, ['number' => $i->number] + ($action === 'share_address' ? ['disclosed_to' => $i->seeker_actor_id] : []));
            $other = $action === 'close' ? $i->listing->actor_id : $i->seeker_actor_id;
            $this->notifications->notify($other, 'property_update', $this->label($i->listing, $i));

            return $i;
        });
    }

    public function proposeViewing(User $user, Actor $actor, string $inquiryId, Carbon $start, int $minutes): PropertyViewing
    {
        [$i, $side] = $this->inquiry($user, $actor, $inquiryId);
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::SubmitQuotes : OrgAbility::PostRequests, true);
        if (! in_array($i->status, PropertyInquiry::OPEN, true)) {
            throw new DomainException('property.not_open', 409);
        }
        if ($start->lte(now()->addHour()) || $start->gt(now()->addDays(60)) || $minutes < 15 || $minutes > 240) {
            throw new DomainException('property.invalid_time', 422);
        }
        if (PropertyViewing::query()->where('inquiry_id', $i->id)->whereIn('status', ['proposed', 'confirmed'])->exists()) {
            throw new DomainException('property.viewing_exists', 409);
        }
        $v = new PropertyViewing;
        $v->forceFill(['inquiry_id' => $i->id, 'listing_id' => $i->listing_id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($minutes),
            'proposed_by' => $side, 'exclusive' => $i->listing->exclusive_viewings])->save();
        $this->audit->record('property.viewing_proposed', $user, $v, ['inquiry' => $i->number]);
        $this->notifications->notify($side === 'owner' ? $i->seeker_actor_id : $i->listing->actor_id, 'property_update', $this->label($i->listing, $i));

        return $v;
    }

    /** confirm (the other side of the proposer) | alternative (owner, new time) | decline | cancel (either, reason) | completed | no_show (owner, after start). */
    public function viewingAction(User $user, Actor $actor, string $viewingId, string $action, ?string $reason = null, ?Carbon $alt = null): PropertyViewing
    {
        $v = PropertyViewing::query()->find($viewingId) ?? throw new DomainException('not_found', 404);
        [$i, $side] = $this->inquiry($user, $actor, $v->inquiry_id);
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::SubmitQuotes : OrgAbility::PostRequests, true);

        try {
            return DB::transaction(function () use ($user, $i, $side, $viewingId, $action, $reason, $alt) {
                $v = PropertyViewing::query()->lockForUpdate()->find($viewingId);
                switch ($action) {
                    case 'confirm':
                        if ($v->status !== 'proposed' || $v->proposed_by === $side || $v->starts_at->isPast()) {
                            throw new DomainException('property.wrong_status', 409);
                        }
                        $v->forceFill(['status' => 'confirmed'])->save();
                        break;
                    case 'alternative':
                        if ($side !== 'owner' || $v->status !== 'proposed' || $v->proposed_by !== 'seeker') {
                            throw new DomainException('property.wrong_status', 409);
                        }
                        if ($alt === null || $alt->lte(now()->addHour()) || $alt->gt(now()->addDays(60))) {
                            throw new DomainException('property.invalid_time', 422);
                        }
                        $len = $v->starts_at->diffInMinutes($v->ends_at);
                        $v->forceFill(['alt_starts_at' => $v->starts_at, 'starts_at' => $alt, 'ends_at' => $alt->copy()->addMinutes((int) $len), 'proposed_by' => 'owner'])->save();
                        break;
                    case 'decline':
                        if ($v->status !== 'proposed' || $v->proposed_by === $side) {
                            throw new DomainException('property.wrong_status', 409);
                        }
                        $v->forceFill(['status' => 'declined'])->save();
                        break;
                    case 'cancel':
                        if (! in_array($v->status, ['proposed', 'confirmed'], true)) {
                            throw new DomainException('property.wrong_status', 409);
                        }
                        if ($this->nullable($reason) === null) {
                            throw new DomainException('property.text_required', 422);
                        }
                        $v->forceFill(['status' => 'cancelled', 'cancelled_by' => $side, 'cancel_reason' => trim((string) $reason)])->save();
                        break;
                    case 'completed':
                    case 'no_show':
                        if ($side !== 'owner' || $v->status !== 'confirmed' || $v->starts_at->isFuture()) {
                            throw new DomainException('property.wrong_status', 409);
                        }
                        $v->forceFill(['status' => $action])->save();
                        break;
                    default:
                        throw new DomainException('not_found', 404);
                }
                $this->audit->record('property.viewing_'.$action, $user, $v, ['inquiry' => $i->number]);
                $this->notifications->notify($side === 'owner' ? $i->seeker_actor_id : $i->listing->actor_id, 'property_update', $this->label($i->listing, $i));

                return $v;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new DomainException('property.slot_taken', 409);
            }
            throw $e;
        }
    }

    /** True when the seeker may see the exact address: shared by the owner, or a confirmed/completed viewing (WH-04). */
    public function addressVisibleToSeeker(PropertyInquiry $i): bool
    {
        return $i->address_shared_at !== null
            || PropertyViewing::query()->where('inquiry_id', $i->id)->whereIn('status', ['confirmed', 'completed'])->exists();
    }

    // ------------------------------------------------------------------ messages

    /** @return Collection<int, PropertyMessage> */
    public function messages(User $user, Actor $actor, string $inquiryId): Collection
    {
        [$i] = $this->inquiry($user, $actor, $inquiryId);
        PropertyMessage::query()->where('inquiry_id', $i->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

        return PropertyMessage::query()->where('inquiry_id', $i->id)->orderBy('created_at')->get();
    }

    public function send(User $user, Actor $actor, string $inquiryId, string $body): PropertyMessage
    {
        [$i, $side] = $this->inquiry($user, $actor, $inquiryId);
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::SubmitQuotes : OrgAbility::PostRequests, true);
        if (! in_array($i->status, PropertyInquiry::OPEN, true)) {
            throw new DomainException('property.not_open', 409);
        }
        SafetyService::guard($actor->id, $side === 'owner' ? $i->seeker_actor_id : $i->listing->actor_id);
        $m = $this->storeMessage($i, $actor, $body);
        $this->notifications->notify($side === 'owner' ? $i->seeker_actor_id : $i->listing->actor_id, 'property_message', $this->label($i->listing, $i) + ['key' => 'pm-'.$i->id], 'pm-'.$i->id);

        return $m;
    }

    // ------------------------------------------------------------------ staff (WH-07)

    /** approve | changes | reject | pause | unpause. Staff never edit the owner's terms. */
    public function moderate(StaffUser $staff, string $id, string $action, ?string $note): PropertyListing
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $note = $this->nullable($note);
        if (in_array($action, ['changes', 'reject', 'pause'], true) && $note === null) {
            throw new DomainException('property.text_required', 422);
        }

        return DB::transaction(function () use ($staff, $id, $action, $note) {
            $l = PropertyListing::query()->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            $ok = match ($action) {
                'approve' => $l->status === 'submitted',
                'changes', 'reject' => in_array($l->status, ['submitted', 'published', 'paused'], true),
                'pause' => $l->status === 'published',
                'unpause' => $l->status === 'paused',
                default => throw new DomainException('not_found', 404),
            };
            if (! $ok) {
                throw new DomainException('property.wrong_status', 409);
            }
            if (in_array($action, ['approve', 'unpause'], true) && ! $this->ownerVerified($l->actor_id)) {
                throw new DomainException('property.owner_not_verified', 409);
            }
            $days = (int) $this->setting('property.reconfirm_days');
            match ($action) {
                'approve' => $l->forceFill(['status' => 'published', 'published_at' => $l->published_at ?? now(), 'confirmed_at' => now(),
                    'expires_at' => now()->addDays($days), 'reminded_at' => null, 'staff_note' => null]),
                'unpause' => $l->forceFill(['status' => 'published', 'staff_note' => null]),
                'changes' => $l->forceFill(['status' => 'changes_requested', 'staff_note' => $note]),
                'reject' => $l->forceFill(['status' => 'rejected', 'staff_note' => $note]),
                'pause' => $l->forceFill(['status' => 'paused', 'staff_note' => $note]),
            };
            $l->save();
            $this->audit->record('property.listing_'.$action, $staff, $l, ['number' => $l->number]);
            $this->notifications->notify($l->actor_id, 'property_update', $this->label($l, null));

            return $l;
        });
    }

    /** Hourly: remind owners 3 days before expiry, expire stale listings, expire past proposed viewings. @return array{expired: int, reminded: int, viewings: int} */
    public function expire(): array
    {
        $reminded = 0;
        foreach (PropertyListing::query()->where('status', 'published')->whereNull('reminded_at')->where('expires_at', '<=', now()->addDays(3))
            ->where('expires_at', '>', now())->get() as $l) {
            $l->forceFill(['reminded_at' => now()])->save();
            $this->notifications->notify($l->actor_id, 'property_update', $this->label($l, null));
            $reminded++;
        }
        $expired = 0;
        foreach (PropertyListing::query()->where('status', 'published')->where('expires_at', '<=', now())->get() as $l) {
            $l->forceFill(['status' => 'expired'])->save();
            $this->notifications->notify($l->actor_id, 'property_update', $this->label($l, null));
            $expired++;
        }
        $viewings = PropertyViewing::query()->where('status', 'proposed')->where('starts_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);

        return ['expired' => $expired, 'reminded' => $reminded, 'viewings' => $viewings];
    }

    // ------------------------------------------------------------------ internals

    /**
     * Up to four published listings side by side (WH-04), in the order asked; hidden or unknown ids are skipped.
     *
     * @param  list<string>  $ids
     * @return list<PropertyListing>
     */
    public function compare(array $ids): array
    {
        $ids = array_values(array_unique(array_slice($ids, 0, 4)));
        $found = $this->visible()->whereIn('id', $ids)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (string $id) => $found->get($id), $ids)));
    }

    /** @return Builder<PropertyListing> */
    private function visible(): Builder
    {
        return PropertyListing::query()->where('status', 'published')
            ->whereIn('actor_id', ActorRole::query()->where('role', Role::PropertyProvider->value)->where('status', ActorRole::STATUS_ACTIVE)->select('actor_id'))
            ->whereIn('category_id', Category::query()->where('module', 'property')->where('enabled', true)->select('id'));
    }

    private function owner(User $user, Actor $actor, OrgAbility $ability, bool $needsVerified): void
    {
        $this->access->authorize($user, $actor, $ability, $ability !== OrgAbility::ViewActivity);
        $role = $actor->roles()->where('role', Role::PropertyProvider->value)->first();
        if ($role === null || ! in_array($role->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true)) {
            throw new DomainException('property.not_provider', 403);
        }
        if ($needsVerified && $role->status !== ActorRole::STATUS_ACTIVE) {
            throw new DomainException('property.not_verified', 403);
        }
    }

    private function ownerVerified(string $actorId): bool
    {
        return ActorRole::query()->where('actor_id', $actorId)->where('role', Role::PropertyProvider->value)->where('status', ActorRole::STATUS_ACTIVE)->exists();
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} public lat, public lng (coarsened), exact "lat,lng" (private) */
    private function point(mixed $lat, mixed $lng): array
    {
        if ($this->nullable($lat) === null || $this->nullable($lng) === null) {
            return [null, null, null];
        }
        $la = (float) $lat;
        $lo = (float) $lng;
        if ($la < 5.9 || $la > 9.9 || $lo < 79.6 || $lo > 81.95) {
            throw new DomainException('property.invalid_point', 422);
        }
        $snap = fn (float $v): string => number_format(round($v / self::GRID) * self::GRID + self::GRID / 2, 5, '.', '');

        return [$snap($la), $snap($lo), number_format($la, 6, '.', '').','.number_format($lo, 6, '.', '')];
    }

    private function storeMessage(PropertyInquiry $i, Actor $actor, string $body): PropertyMessage
    {
        $m = new PropertyMessage;
        $m->forceFill(['inquiry_id' => $i->id, 'sender_actor_id' => $actor->id, 'body' => trim($body)])->save();

        return $m;
    }

    /** @return array<string, string> */
    private function label(PropertyListing $l, ?PropertyInquiry $i): array
    {
        return ['listing_id' => $l->id, 'number' => $i?->number ?? $l->number, 'title' => mb_substr($l->title, 0, 80)] + ($i === null ? [] : ['inquiry_id' => $i->id]);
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
