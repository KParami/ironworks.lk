<?php

namespace App\Domain\Trust\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Reviews\Models\Review;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Models\ActorBlock;
use App\Domain\Trust\Models\SafetyReport;
use App\Support\Api\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Report and block (IW-095, TRUST5-05, FR-ID-07). A report is seen only by the reporter and moderation staff; the
 * reported party is never told who reported. A block stops new contact and new messages in both directions; work
 * already agreed (bookings, orders, leases, applications) keeps its status actions so obligations survive.
 */
class SafetyService
{
    /** target type => [model class, owner actor column] */
    public const TARGETS = [
        'actor' => [Actor::class, 'id'],
        'rental_item' => [RentalItem::class, 'actor_id'],
        'material_product' => [MaterialProduct::class, 'actor_id'],
        'property_listing' => [PropertyListing::class, 'actor_id'],
        'job_vacancy' => [JobVacancy::class, 'employer_actor_id'],
        'service_request' => [ServiceRequest::class, 'customer_actor_id'],
        'labour_request' => [LabourRequest::class, 'customer_actor_id'],
        'review' => [Review::class, 'customer_actor_id'],
    ];

    public const REASONS = ['scam', 'fee_request', 'fake', 'unsafe', 'abusive', 'discrimination', 'spam', 'wrong_info', 'other'];

    /** Reasons that go to the top of the staff queue (fraud and physical safety). */
    public const URGENT = ['scam', 'unsafe', 'fee_request'];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ blocks

    /** Throws when either actor has blocked the other. The message does not say who blocked whom. */
    public static function guard(string $actorId, ?string $otherActorId): void
    {
        if ($otherActorId === null || $otherActorId === $actorId) {
            return;
        }
        $blocked = ActorBlock::query()
            ->where(fn ($q) => $q->where('blocker_actor_id', $actorId)->where('blocked_actor_id', $otherActorId))
            ->orWhere(fn ($q) => $q->where('blocker_actor_id', $otherActorId)->where('blocked_actor_id', $actorId))
            ->exists();
        if ($blocked) {
            throw new DomainException('safety.blocked', 403);
        }
    }

    public function block(User $user, Actor $actor, string $targetActorId): ActorBlock
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        if ($targetActorId === $actor->id) {
            throw new DomainException('safety.self', 409);
        }
        Actor::query()->find($targetActorId) ?? throw new DomainException('not_found', 404);
        $b = ActorBlock::query()->where('blocker_actor_id', $actor->id)->where('blocked_actor_id', $targetActorId)->first();
        if ($b !== null) {
            return $b;
        }
        $b = new ActorBlock;
        $b->forceFill(['blocker_actor_id' => $actor->id, 'blocked_actor_id' => $targetActorId, 'created_by_user_id' => $user->id, 'created_at' => now()]);
        try {
            DB::transaction(fn () => $b->save());
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '23505') {
                throw $e;
            }

            return ActorBlock::query()->where('blocker_actor_id', $actor->id)->where('blocked_actor_id', $targetActorId)->firstOrFail();
        }
        $this->audit->record('safety.blocked', $user, $b, []);

        return $b;
    }

    public function unblock(User $user, Actor $actor, string $targetActorId): void
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $n = ActorBlock::query()->where('blocker_actor_id', $actor->id)->where('blocked_actor_id', $targetActorId)->delete();
        if ($n > 0) {
            $this->audit->record('safety.unblocked', $user, $actor, []);
        }
    }

    /** @return Collection<int, ActorBlock> */
    public function blocks(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return ActorBlock::query()->where('blocker_actor_id', $actor->id)->latest('created_at')->get();
    }

    // ------------------------------------------------------------------ reports

    /** @param array{target_type: string, target_id: string, reason: string, details?: ?string, context?: ?string} $d */
    public function report(User $user, Actor $actor, array $d): SafetyReport
    {
        // Not "mutating": a suspended account can still report abuse.
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        [$class, $ownerColumn] = self::TARGETS[$d['target_type']] ?? throw new DomainException('safety.invalid_target', 422);
        $target = $class::query()->find($d['target_id']) ?? throw new DomainException('not_found', 404);
        $owner = $target->getAttribute($ownerColumn);
        if ($owner === $actor->id) {
            throw new DomainException('safety.own_content', 409);
        }
        $limit = (int) $this->config->effectiveValues()['safety.max_reports_per_day'];
        if (SafetyReport::query()->where('reporter_actor_id', $actor->id)->where('created_at', '>=', now()->subDay())->count() >= $limit) {
            throw new DomainException('safety.too_many', 429);
        }
        $details = isset($d['details']) ? trim((string) $d['details']) : '';
        $context = isset($d['context']) ? trim((string) $d['context']) : '';
        $r = new SafetyReport;
        $r->forceFill([
            'number' => 'RPT-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'reporter_user_id' => $user->id, 'reporter_actor_id' => $actor->id,
            'target_type' => $d['target_type'], 'target_id' => $target->getKey(), 'target_actor_id' => $owner, 'reason' => $d['reason'],
            'details' => $details === '' ? null : $details, 'context' => $context === '' ? null : $context,
            'urgent' => in_array($d['reason'], self::URGENT, true), 'status' => 'open',
        ]);
        try {
            DB::transaction(fn () => $r->save());
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw new DomainException('safety.already_reported', 409);
            }
            throw $e;
        }
        $this->audit->record('safety.reported', $user, $r, ['type' => $r->target_type, 'reason' => $r->reason]);

        return $r;
    }

    /** @return Collection<int, SafetyReport> */
    public function myReports(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return SafetyReport::query()->where('reporter_actor_id', $actor->id)->latest()->limit(100)->get();
    }

    // ------------------------------------------------------------------ staff

    public function take(StaffUser $staff, string $id): SafetyReport
    {
        $this->staffCan($staff);

        return DB::transaction(function () use ($staff, $id) {
            $r = SafetyReport::query()->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if (! in_array($r->status, SafetyReport::OPEN, true)) {
                throw new DomainException('safety.resolved', 409);
            }
            $r->forceFill(['status' => 'reviewing', 'assigned_staff_id' => $staff->id])->save();
            $this->audit->record('safety.report_taken', $staff, $r, ['number' => $r->number]);

            return $r;
        });
    }

    /** outcome: actioned (something was done, e.g. a listing paused) | dismissed. A note is always required. */
    public function resolve(StaffUser $staff, string $id, string $outcome, string $note): SafetyReport
    {
        $this->staffCan($staff);
        if (! in_array($outcome, ['actioned', 'dismissed'], true)) {
            throw new DomainException('safety.invalid_outcome', 422);
        }
        if (trim($note) === '') {
            throw new DomainException('safety.note_required', 422);
        }
        $r = DB::transaction(function () use ($staff, $id, $outcome, $note) {
            $r = SafetyReport::query()->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if (! in_array($r->status, SafetyReport::OPEN, true)) {
                throw new DomainException('safety.resolved', 409);
            }
            $r->forceFill(['status' => $outcome, 'outcome' => $outcome, 'resolution_note' => trim($note), 'resolved_at' => now(), 'assigned_staff_id' => $staff->id])->save();
            $this->audit->record('safety.report_resolved', $staff, $r, ['number' => $r->number, 'outcome' => $outcome]);

            return $r;
        });
        // The reporter learns that the report was reviewed, never what happened to the other person.
        $this->notifications->notify($r->reporter_actor_id, 'report_update', ['number' => $r->number, 'title' => $r->number], 'rp-'.$r->id);

        return $r;
    }

    private function staffCan(StaffUser $staff): void
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
    }
}
