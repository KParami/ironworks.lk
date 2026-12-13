<?php

namespace App\Domain\Property\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Content\Services\LegalService;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseEvent;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Models\PropertyListing;
use App\Support\Api\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lease offers and lease records (IW-090; WH-06/08).
 *  Owner (verified PROPERTY_PROVIDER) sends a versioned offer on an inquiry; a change is a new version and earlier
 *  versions are kept unchanged (database trigger). The seeker accepts one exact version and acknowledges the current
 *  admin-published lease terms (legal document `lease_terms`); acceptance creates a lease record that holds the
 *  premises for the dates — overlapping holds are refused by the database, so concurrent acceptances have one winner.
 *  The owner confirms or declines. Handover, notices, payment declarations and return are append-only records.
 *  Nothing here collects or holds money, and the app record does not replace the legal formalities of a lease.
 */
class LeaseService
{
    public const EVENT_KINDS = ['handover', 'note', 'payment_declared', 'renewal_request', 'termination_notice', 'return', 'dispute'];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly PropertyService $property,
        private readonly LegalService $legal,
    ) {}

    // ------------------------------------------------------------------ offers

    /** @param array<string, mixed> $data */
    public function sendOffer(User $user, Actor $actor, string $inquiryId, array $data): PropertyLeaseOffer
    {
        [$i, $side] = $this->property->inquiry($user, $actor, $inquiryId);
        if ($side !== 'owner') {
            throw new DomainException('auth.forbidden', 403);
        }
        $this->access->authorize($user, $actor, OrgAbility::SubmitQuotes, true);
        if (! ActorRole::query()->where('actor_id', $actor->id)->where('role', Role::PropertyProvider->value)->where('status', ActorRole::STATUS_ACTIVE)->exists()) {
            throw new DomainException('property.not_verified', 403);
        }
        if (! in_array($i->status, PropertyInquiry::OPEN, true)) {
            throw new DomainException('property.not_open', 409);
        }
        $today = today('Asia/Colombo')->toDateString();
        if ($data['start_date'] < $today || $data['end_date'] < $data['start_date'] || $data['valid_until'] < $today || $data['valid_until'] > $data['start_date']) {
            throw new DomainException('lease.invalid_dates', 422);
        }

        return DB::transaction(function () use ($user, $i, $data) {
            PropertyInquiry::query()->whereKey($i->id)->lockForUpdate()->first();
            if (PropertyLease::query()->whereIn('offer_id', PropertyLeaseOffer::query()->where('inquiry_id', $i->id)->select('id'))
                ->whereIn('status', PropertyLease::HOLDING)->exists()) {
                throw new DomainException('lease.already_accepted', 409);
            }
            PropertyLeaseOffer::query()->where('inquiry_id', $i->id)->where('status', 'sent')->get()
                ->each(fn (PropertyLeaseOffer $o) => $o->forceFill(['status' => 'superseded'])->save());
            $o = new PropertyLeaseOffer;
            $o->forceFill([
                'inquiry_id' => $i->id, 'listing_id' => $i->listing_id, 'owner_actor_id' => $i->listing->actor_id, 'seeker_actor_id' => $i->seeker_actor_id,
                'version' => (int) PropertyLeaseOffer::query()->where('inquiry_id', $i->id)->max('version') + 1,
                'unit' => trim($data['unit']), 'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'rent' => $data['rent'],
                'rent_period' => $data['rent_period'], 'payment_schedule' => trim($data['payment_schedule']),
                'deposit' => $this->nullable($data['deposit'] ?? null), 'advance' => $this->nullable($data['advance'] ?? null),
                'fees' => $this->nullable($data['fees'] ?? null), 'inclusions' => $this->nullable($data['inclusions'] ?? null),
                'restrictions' => $this->nullable($data['restrictions'] ?? null), 'maintenance' => $this->nullable($data['maintenance'] ?? null),
                'notice_days' => $this->nullable($data['notice_days'] ?? null), 'renewal' => $this->nullable($data['renewal'] ?? null),
                'conditions' => $this->nullable($data['conditions'] ?? null), 'valid_until' => $data['valid_until'],
            ])->save();
            $this->audit->record('lease.offer_sent', $user, $o, ['inquiry' => $i->number, 'version' => $o->version]);
            $this->notifications->notify($i->seeker_actor_id, 'lease_update', $this->label($i, null));

            return $o;
        });
    }

    /** @return Collection<int, PropertyLeaseOffer> all versions, newest first */
    public function offers(User $user, Actor $actor, string $inquiryId): Collection
    {
        [$i] = $this->property->inquiry($user, $actor, $inquiryId);

        return PropertyLeaseOffer::query()->where('inquiry_id', $i->id)->orderByDesc('version')->get();
    }

    /** Owner withdraws a sent offer; seeker declines it. */
    public function closeOffer(User $user, Actor $actor, string $offerId, string $action): PropertyLeaseOffer
    {
        $o = PropertyLeaseOffer::query()->find($offerId) ?? throw new DomainException('not_found', 404);
        [$i, $side] = $this->property->inquiry($user, $actor, $o->inquiry_id);
        if (($action === 'withdraw') !== ($side === 'owner')) {
            throw new DomainException('auth.forbidden', 403);
        }
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::SubmitQuotes : OrgAbility::PostRequests, true);

        return DB::transaction(function () use ($user, $i, $offerId, $action, $side) {
            $o = PropertyLeaseOffer::query()->lockForUpdate()->find($offerId);
            if ($o->status !== 'sent') {
                throw new DomainException('lease.offer_not_open', 409);
            }
            $o->forceFill(['status' => $action === 'withdraw' ? 'withdrawn' : 'declined'])->save();
            $this->audit->record('lease.offer_'.$action, $user, $o, ['inquiry' => $i->number, 'version' => $o->version]);
            $this->notifications->notify($side === 'owner' ? $i->seeker_actor_id : $i->listing->actor_id, 'lease_update', $this->label($i, null));

            return $o;
        });
    }

    /**
     * Seeker accepts one exact version and acknowledges the current lease terms. The database refuses a second hold on
     * overlapping dates for the same premises, so of two concurrent acceptances only one succeeds (409 for the other).
     */
    public function accept(User $user, Actor $actor, string $offerId, int $version, int $termsVersion, string $locale): PropertyLease
    {
        $o = PropertyLeaseOffer::query()->find($offerId) ?? throw new DomainException('not_found', 404);
        [$i, $side] = $this->property->inquiry($user, $actor, $o->inquiry_id);
        if ($side !== 'seeker') {
            throw new DomainException('auth.forbidden', 403);
        }
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards, true);
        $terms = $this->legal->current('lease_terms');
        if ($terms === null) {
            throw new DomainException('lease.terms_missing', 409);
        }
        if ($terms->version !== $termsVersion) {
            throw new DomainException('legal.version_changed', 409);
        }

        try {
            return DB::transaction(function () use ($user, $i, $offerId, $version, $terms, $locale) {
                $o = PropertyLeaseOffer::query()->lockForUpdate()->find($offerId);
                if ($o->version !== $version) {
                    throw new DomainException('lease.version_changed', 409);
                }
                if ($o->status !== 'sent' || $o->valid_until->toDateString() < today('Asia/Colombo')->toDateString()) {
                    throw new DomainException('lease.offer_not_open', 409);
                }
                $o->forceFill(['status' => 'accepted'])->save();
                $l = new PropertyLease;
                $l->forceFill([
                    'number' => 'LSE-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'offer_id' => $o->id, 'listing_id' => $o->listing_id,
                    'owner_actor_id' => $o->owner_actor_id, 'seeker_actor_id' => $o->seeker_actor_id, 'start_date' => $o->start_date, 'end_date' => $o->end_date,
                    'status' => 'accepted', 'terms_document_id' => $terms->id, 'terms_version' => $terms->version, 'terms_locale' => $locale, 'acknowledged_at' => now(),
                ])->save();
                PropertyListing::query()->whereKey($o->listing_id)->update(['occupancy' => 'held', 'updated_at' => now()]);
                $this->event($l, null, 'system', 'status', 'accepted v'.$o->version);
                $this->audit->record('lease.accepted', $user, $l, ['offer_version' => $o->version, 'terms_version' => $terms->version, 'locale' => $locale]);
                $this->notifications->notify($o->owner_actor_id, 'lease_update', $this->label($i, $l));

                return $l;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new DomainException('lease.overlap', 409);
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------ leases

    /** @return array{0: PropertyLease, 1: string} */
    public function lease(User $user, Actor $actor, string $id): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $l = PropertyLease::query()->with(['offer', 'listing', 'events'])->find($id) ?? throw new DomainException('not_found', 404);

        return match ($actor->id) {
            $l->owner_actor_id => [$l, 'owner'],
            $l->seeker_actor_id => [$l, 'seeker'],
            default => throw new DomainException('not_found', 404),
        };
    }

    /** @return Collection<int, PropertyLease> */
    public function myLeases(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return PropertyLease::query()->with(['offer', 'listing'])->where(fn ($q) => $q->where('owner_actor_id', $actor->id)->orWhere('seeker_actor_id', $actor->id))
            ->latest()->get();
    }

    /** confirm | decline (owner, accepted) · cancel (either, before start, reason). */
    public function transition(User $user, Actor $actor, string $id, string $action, ?string $reason): PropertyLease
    {
        [$l, $side] = $this->lease($user, $actor, $id);
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::ConfirmAwards : OrgAbility::PostRequests, true);
        if (in_array($action, ['decline', 'cancel'], true) && $this->nullable($reason) === null) {
            throw new DomainException('property.text_required', 422);
        }

        return DB::transaction(function () use ($user, $actor, $side, $id, $action, $reason) {
            $l = PropertyLease::query()->lockForUpdate()->find($id);
            $today = today('Asia/Colombo')->toDateString();
            $ok = match ($action) {
                'confirm', 'decline' => $side === 'owner' && $l->status === 'accepted',
                'cancel' => in_array($l->status, ['accepted', 'confirmed'], true) && $l->start_date->toDateString() > $today,
                default => throw new DomainException('not_found', 404),
            };
            if (! $ok) {
                throw new DomainException('lease.wrong_status', 409);
            }
            $status = ['confirm' => 'confirmed', 'decline' => 'declined', 'cancel' => 'cancelled'][$action];
            $l->forceFill(['status' => $status, 'confirmed_at' => $action === 'confirm' ? now() : $l->confirmed_at,
                'closed_reason' => $action === 'confirm' ? null : trim((string) $reason), 'closed_by' => $action === 'confirm' ? null : $side])->save();
            PropertyListing::query()->whereKey($l->listing_id)->update(['occupancy' => $action === 'confirm' ? 'leased' : 'available', 'updated_at' => now()]);
            $this->event($l, $actor, $side, 'status', $status.($action === 'confirm' ? '' : ': '.trim((string) $reason)));
            $this->audit->record('lease.'.$status, $user, $l, ['number' => $l->number]);
            $this->notifications->notify($side === 'owner' ? $l->seeker_actor_id : $l->owner_actor_id, 'lease_update', $this->leaseLabel($l));

            return $l;
        });
    }

    /** Append a record. `return` by the owner on an active lease ends it; `dispute` marks the lease disputed. @param array<string, mixed> $data */
    public function record(User $user, Actor $actor, string $id, array $data): PropertyLeaseEvent
    {
        [$l, $side] = $this->lease($user, $actor, $id);
        $this->access->authorize($user, $actor, $side === 'owner' ? OrgAbility::UpdateProjects : OrgAbility::PostRequests, true);
        $kind = $data['kind'];
        if (! in_array($l->status, ['confirmed', 'active', 'disputed'], true) && ! ($kind === 'note' && $l->status === 'accepted')) {
            throw new DomainException('lease.wrong_status', 409);
        }
        if ($kind === 'return' && ($side !== 'owner' || $l->status !== 'active')) {
            throw new DomainException('lease.wrong_status', 409);
        }

        return DB::transaction(function () use ($user, $actor, $l, $side, $kind, $data) {
            $e = $this->event($l, $actor, $side, $kind, trim($data['body']), $this->nullable($data['amount'] ?? null), $this->nullable($data['event_date'] ?? null));
            if ($kind === 'return') {
                $l->forceFill(['status' => 'ended'])->save();
                PropertyListing::query()->whereKey($l->listing_id)->update(['occupancy' => 'available', 'updated_at' => now()]);
            } elseif ($kind === 'dispute' && $l->status !== 'disputed') {
                $l->forceFill(['status' => 'disputed'])->save();
            }
            $this->audit->record('lease.record_'.$kind, $user, $l, ['number' => $l->number]);
            $this->notifications->notify($side === 'owner' ? $l->seeker_actor_id : $l->owner_actor_id, 'lease_update', $this->leaseLabel($l), 'lease-'.$l->id);

            return $e;
        });
    }

    /** Daily: confirmed → active on the start date; sent offers past their date → expired. @return array{activated: int, expired_offers: int} */
    public function tick(): array
    {
        $today = today('Asia/Colombo')->toDateString();
        $activated = 0;
        foreach (PropertyLease::query()->where('status', 'confirmed')->where('start_date', '<=', $today)->get() as $l) {
            $l->forceFill(['status' => 'active'])->save();
            $this->event($l, null, 'system', 'status', 'active');
            $activated++;
        }
        $expired = 0;
        foreach (PropertyLeaseOffer::query()->where('status', 'sent')->where('valid_until', '<', $today)->get() as $o) {
            $o->forceFill(['status' => 'expired'])->save();
            $expired++;
        }

        return ['activated' => $activated, 'expired_offers' => $expired];
    }

    // ------------------------------------------------------------------ internals

    private function event(PropertyLease $l, ?Actor $actor, string $side, string $kind, string $body, ?string $amount = null, ?string $date = null): PropertyLeaseEvent
    {
        $e = new PropertyLeaseEvent;
        $e->forceFill(['lease_id' => $l->id, 'actor_id' => $actor?->id ?? ($side === 'seeker' ? $l->seeker_actor_id : $l->owner_actor_id), 'side' => $side,
            'kind' => $kind, 'body' => mb_substr($body, 0, 2000), 'amount' => $amount, 'event_date' => $date])->save();

        return $e;
    }

    /** @return array<string, string> */
    private function label(PropertyInquiry $i, ?PropertyLease $l): array
    {
        return ['inquiry_id' => $i->id, 'listing_id' => $i->listing_id, 'number' => $l?->number ?? $i->number, 'title' => mb_substr($i->listing->title, 0, 80)]
            + ($l === null ? [] : ['lease_id' => $l->id]);
    }

    /** @return array<string, string> */
    private function leaseLabel(PropertyLease $l): array
    {
        return ['lease_id' => $l->id, 'listing_id' => $l->listing_id, 'number' => $l->number, 'title' => mb_substr((string) PropertyListing::query()->whereKey($l->listing_id)->value('title'), 0, 80)];
    }

    private function nullable(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
