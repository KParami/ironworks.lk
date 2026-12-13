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
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Reviews\Models\Review;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Models\ActorBlock;
use App\Domain\Trust\Models\SafetyReport;
use App\Support\Api\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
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
        'provider_profile' => [ProviderProfile::class, 'actor_id'],
    ];

    /**
     * Conversations that can be reported or blocked from inside (IW-096): kind => [parties query (a, b), message table, thread column].
     * The other party is always worked out here, so clients never need the other person's account id.
     */
    public const CONVERSATIONS = [
        'quote' => ['SELECT q.provider_actor_id AS a, r.customer_actor_id AS b FROM quotes q JOIN service_requests r ON r.id = q.request_id WHERE q.id = ?', 'quote_messages', 'quote_id'],
        'rental_booking' => ['SELECT provider_actor_id AS a, customer_actor_id AS b FROM rental_bookings WHERE id = ?', 'rental_messages', 'booking_id'],
        'material_order' => ['SELECT supplier_actor_id AS a, customer_actor_id AS b FROM material_orders WHERE id = ?', 'material_messages', 'order_id'],
        'material_quote' => ['SELECT q.supplier_actor_id AS a, r.customer_actor_id AS b FROM material_quotes q JOIN material_rfqs r ON r.id = q.rfq_id WHERE q.id = ?', 'material_quote_messages', 'quote_id'],
        'labour_offer' => ['SELECT o.provider_actor_id AS a, r.customer_actor_id AS b FROM labour_offers o JOIN labour_requests r ON r.id = o.request_id WHERE o.id = ?', 'labour_messages', 'offer_id'],
        'property_inquiry' => ['SELECT l.actor_id AS a, i.seeker_actor_id AS b FROM property_inquiries i JOIN property_listings l ON l.id = i.listing_id WHERE i.id = ?', 'property_messages', 'inquiry_id'],
        'job_application' => ['SELECT v.employer_actor_id AS a, j.worker_actor_id AS b FROM job_applications j JOIN job_vacancies v ON v.id = j.vacancy_id WHERE j.id = ?', 'job_messages', 'application_id'],
    ];

    public const EVIDENCE_LIMIT = 20;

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

    /** Block the owner of a listing/profile, or the other side of a conversation, without the client knowing their account id. */
    public function blockTarget(User $user, Actor $actor, string $type, string $id, ?string $conversationKind): ActorBlock
    {
        $other = $type === 'conversation' ? $this->otherParty($actor, (string) $conversationKind, $id) : $this->ownerOf($type, $id);
        if ($other === null) {
            throw new DomainException('safety.invalid_target', 422);
        }

        return $this->block($user, $actor, $other);
    }

    private function ownerOf(string $type, string $id): ?string
    {
        if ($type === 'conversation') {
            throw new DomainException('safety.invalid_target', 422);
        }
        [$class, $ownerColumn] = self::TARGETS[$type] ?? throw new DomainException('safety.invalid_target', 422);
        $target = $class::query()->find($id) ?? throw new DomainException('not_found', 404);

        return $target->getAttribute($ownerColumn);
    }

    /** The other side of a conversation the actor takes part in; 404 for anyone else (no existence oracle). */
    private function otherParty(Actor $actor, string $kind, string $id): string
    {
        [$sql] = self::CONVERSATIONS[$kind] ?? throw new DomainException('safety.invalid_target', 422);
        $row = DB::selectOne($sql, [$id]);
        if ($row === null || ! in_array($actor->id, [$row->a, $row->b], true) || $row->a === $row->b) {
            throw new DomainException('not_found', 404);
        }

        return $row->a === $actor->id ? $row->b : $row->a;
    }

    /**
     * The latest messages of a conversation, copied with the reporter's consent. Senders are recorded only as
     * "reporter" or "other"; no account ids, phone numbers or files.
     *
     * @return list<array{from: string, body: string, at: string}>
     */
    private function snapshot(Actor $actor, string $kind, string $id): array
    {
        [, $table, $column] = self::CONVERSATIONS[$kind];
        $rows = DB::table($table)->where($column, $id)->orderByDesc('created_at')->limit(self::EVIDENCE_LIMIT)->get(['sender_actor_id', 'body', 'created_at']);

        return $rows->reverse()->map(fn ($m) => ['from' => $m->sender_actor_id === $actor->id ? 'reporter' : 'other', 'body' => mb_substr((string) $m->body, 0, 2000),
            'at' => Carbon::parse($m->created_at)->utc()->toIso8601ZuluString()])->values()->all();
    }

    // ------------------------------------------------------------------ reports

    /** @param array{target_type: string, target_id: string, reason: string, details?: ?string, conversation_kind?: ?string, include_messages?: bool} $d */
    public function report(User $user, Actor $actor, array $d): SafetyReport
    {
        // Not "mutating": a suspended account can still report abuse.
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $evidence = null;
        if ($d['target_type'] === 'conversation') {
            $kind = (string) ($d['conversation_kind'] ?? '');
            $owner = $this->otherParty($actor, $kind, $d['target_id']);
            $targetId = $d['target_id'];
            $d['context'] = $kind.':'.$targetId;
            if (! empty($d['include_messages'])) {
                $evidence = $this->snapshot($actor, $kind, $targetId);
            }
        } else {
            $owner = $this->ownerOf($d['target_type'], $d['target_id']);
            $targetId = $d['target_id'];
            if ($owner === $actor->id) {
                throw new DomainException('safety.own_content', 409);
            }
            $d['context'] = null;   // a thread reference is only taken from a conversation report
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
            'target_type' => $d['target_type'], 'target_id' => $targetId, 'target_actor_id' => $owner, 'reason' => $d['reason'],
            'details' => $details === '' ? null : $details, 'context' => $context === '' ? null : $context,
            'urgent' => in_array($d['reason'], self::URGENT, true), 'status' => 'open',
            'evidence' => $evidence,
        ]);
        try {
            DB::transaction(fn () => $r->save());
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw new DomainException('safety.already_reported', 409);
            }
            throw $e;
        }
        $this->audit->record('safety.reported', $user, $r, ['type' => $r->target_type, 'reason' => $r->reason, 'evidence' => $evidence !== null]);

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
