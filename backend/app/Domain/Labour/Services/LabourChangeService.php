<?php

namespace App\Domain\Labour\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourChange;
use App\Domain\Labour\Models\LabourIncident;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Models\LabourSiteCode;
use App\Domain\Labour\Models\LabourWorker;
use App\Domain\Notifications\Services\NotificationService;
use App\Support\Api\DomainException;
use App\Support\Security\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Labour supply, part 2 (IW-099, FR-LAB-05/07):
 *  - a daily site code the customer gives at the gate; attendance recorded with it is marked "confirmed with site code";
 *    the code is stored only as a keyed hash and locks after five wrong tries that day;
 *  - change requests on one worker's commitment: replacement (provider proposes an eligible, free worker from a date,
 *    customer approves), extension (either side proposes a later end date, the other approves), removal (customer, with
 *    a reason, from a date). The database still refuses overlapping commitments of one worker;
 *  - safety incidents (injury, near miss, unsafe condition, property damage) reported by either side; both sides see
 *    them and staff see them in the admin labour page.
 */
class LabourChangeService
{
    public const MAX_CODE_TRIES = 5;

    public const INCIDENT_KINDS = ['injury', 'near_miss', 'unsafe_condition', 'property_damage', 'other'];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
    ) {}

    // ------------------------------------------------------------------ site code

    /** Customer: a new six-digit code for today (Sri Lanka date). Returned once; only its keyed hash is stored. */
    public function siteCode(User $user, Actor $actor, string $requestId): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);
        $r = LabourRequest::query()->where('customer_actor_id', $actor->id)->find($requestId) ?? throw new DomainException('not_found', 404);
        $today = now('Asia/Colombo')->toDateString();
        if ($r->status !== 'awarded' && ! LabourOffer::query()->where('request_id', $r->id)->where('status', 'accepted')->exists()) {
            throw new DomainException('labour.not_started', 409);
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $row = LabourSiteCode::query()->where('request_id', $r->id)->where('work_date', $today)->first() ?? new LabourSiteCode;
        $row->forceFill(['request_id' => $r->id, 'work_date' => $today, 'code_hash' => $this->hash($r->id, $code), 'failed_attempts' => 0])->save();
        $this->audit->record('labour.site_code_issued', $user, $r, ['date' => $today]);

        return ['code' => $code, 'work_date' => $today];
    }

    /** Provider side (called before recording attendance). True when the code matches that day's code. */
    public function checkSiteCode(string $requestId, string $workDate, string $code): bool
    {
        $c = LabourSiteCode::query()->where('request_id', $requestId)->where('work_date', $workDate)->first();
        if ($c === null) {
            throw new DomainException('labour.site_code_wrong', 422);
        }
        if ($c->failed_attempts >= self::MAX_CODE_TRIES) {
            throw new DomainException('labour.site_code_locked', 429);
        }
        if (! hash_equals($c->code_hash, $this->hash($requestId, trim($code)))) {
            LabourSiteCode::query()->whereKey($c->id)->increment('failed_attempts');
            throw new DomainException('labour.site_code_wrong', 422);
        }

        return true;
    }

    private function hash(string $requestId, string $code): string
    {
        return Secrets::keyedHash('labour-site-code', $requestId.'|'.$code);
    }

    // ------------------------------------------------------------------ change requests

    /**
     * @param  array{kind: string, reason: string, new_worker_id?: ?string, from_date?: ?string, new_end_date?: ?string}  $d
     */
    public function propose(User $user, Actor $actor, string $assignmentId, array $d): LabourChange
    {
        [$as, $r, $o, $side] = $this->assignmentFor($user, $actor, $assignmentId, true);
        if ($as->released_at !== null || $as->end_date->toDateString() < now('Asia/Colombo')->toDateString()) {
            throw new DomainException('labour.assignment_closed', 409);
        }
        $kind = $d['kind'];
        $today = now('Asia/Colombo')->toDateString();
        $fields = ['new_worker_id' => null, 'from_date' => null, 'new_end_date' => null];
        if ($kind === 'replacement') {
            if ($side !== 'provider') {
                throw new DomainException('auth.forbidden', 403);
            }
            $from = (string) ($d['from_date'] ?? '');
            if ($from < max($today, $as->start_date->toDateString()) || $from > $as->end_date->toDateString()) {
                throw new DomainException('labour.invalid_dates', 422);
            }
            $w = LabourWorker::query()->where('actor_id', $o->provider_actor_id)->where('active', true)->find($d['new_worker_id'] ?? '');
            if ($w === null || $w->id === $as->worker_id || ! in_array($as->skill, $w->skills, true)) {
                throw new DomainException('labour.invalid_worker', 422);
            }
            $fields['new_worker_id'] = $w->id;
            $fields['from_date'] = $from;
        } elseif ($kind === 'extension') {
            $end = (string) ($d['new_end_date'] ?? '');
            if ($end <= $as->end_date->toDateString() || $end > $as->end_date->copy()->addDays(180)->toDateString()) {
                throw new DomainException('labour.invalid_dates', 422);
            }
            $fields['new_end_date'] = $end;
        } else {
            throw new DomainException('labour.invalid_change', 422);
        }
        $c = new LabourChange;
        $c->forceFill($fields + ['request_id' => $r->id, 'assignment_id' => $as->id, 'kind' => $kind, 'proposed_by' => $side, 'proposed_by_user_id' => $user->id,
            'reason' => trim($d['reason']), 'status' => 'pending']);
        try {
            DB::transaction(fn () => $c->save());
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw new DomainException('labour.change_pending', 409);
            }
            throw $e;
        }
        $this->audit->record('labour.change_proposed', $user, $c, ['kind' => $kind]);
        $this->notifications->notify($side === 'customer' ? $o->provider_actor_id : $r->customer_actor_id, 'labour_update', $this->label($r));

        return $c;
    }

    /** The other side approves or declines; the proposer may cancel. Approval applies the change atomically. */
    public function decide(User $user, Actor $actor, string $changeId, string $decision, ?string $note): LabourChange
    {
        $c0 = LabourChange::query()->find($changeId) ?? throw new DomainException('not_found', 404);
        [, $r, $o, $side] = $this->assignmentFor($user, $actor, $c0->assignment_id, true);

        $c = DB::transaction(function () use ($user, $changeId, $decision, $note, $side) {
            $c = LabourChange::query()->lockForUpdate()->find($changeId);
            if ($c->status !== 'pending') {
                throw new DomainException('labour.change_decided', 409);
            }
            $mine = $c->proposed_by === $side;
            if (($decision === 'cancel') !== $mine) {
                throw new DomainException('auth.forbidden', 403);   // only the proposer cancels; only the other side decides
            }
            if ($decision === 'decline' && trim((string) $note) === '') {
                throw new DomainException('labour.reason_required', 422);
            }
            if ($decision === 'approve') {
                $this->apply($c);
            }
            $c->forceFill(['status' => match ($decision) {
                'approve' => 'approved', 'decline' => 'declined', default => 'cancelled'
            },
                'decided_by_user_id' => $user->id, 'decision_note' => $note === null || trim($note) === '' ? null : trim($note), 'decided_at' => now()])->save();

            return $c;
        });
        $this->audit->record('labour.change_'.$c->status, $user, $c, ['kind' => $c->kind]);
        $this->notifications->notify($side === 'customer' ? $o->provider_actor_id : $r->customer_actor_id, 'labour_update', $this->label($r));

        return $c;
    }

    /** Customer removes a worker from a date (no approval needed; the reason is shared with the provider). */
    public function remove(User $user, Actor $actor, string $assignmentId, string $fromDate, string $reason): LabourChange
    {
        [$as, $r, $o, $side] = $this->assignmentFor($user, $actor, $assignmentId, true);
        if ($side !== 'customer') {
            throw new DomainException('auth.forbidden', 403);
        }
        if ($as->released_at !== null || $fromDate < now('Asia/Colombo')->toDateString() || $fromDate < $as->start_date->toDateString() || $fromDate > $as->end_date->toDateString()) {
            throw new DomainException('labour.invalid_dates', 422);
        }
        $c = DB::transaction(function () use ($user, $as, $r, $fromDate, $reason) {
            LabourChange::query()->where('assignment_id', $as->id)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'decided_at' => now(), 'decided_by_user_id' => $user->id, 'updated_at' => now()]);
            $this->shorten(LabourAssignment::query()->lockForUpdate()->find($as->id), $fromDate, 'removed: '.mb_substr(trim($reason), 0, 280));
            $c = new LabourChange;
            $c->forceFill(['request_id' => $r->id, 'assignment_id' => $as->id, 'kind' => 'removal', 'proposed_by' => 'customer', 'proposed_by_user_id' => $user->id,
                'from_date' => $fromDate, 'reason' => trim($reason), 'status' => 'approved', 'decided_by_user_id' => $user->id, 'decided_at' => now()])->save();

            return $c;
        });
        $this->audit->record('labour.worker_removed', $user, $c, []);
        $this->notifications->notify($o->provider_actor_id, 'labour_update', $this->label($r));

        return $c;
    }

    /** @return Collection<int, LabourChange> */
    public function changes(LabourRequest $r, ?LabourOffer $providerOffer): Collection
    {
        $q = LabourChange::query()->where('request_id', $r->id)->latest();
        if ($providerOffer !== null) {
            $q->whereIn('assignment_id', LabourAssignment::query()->where('offer_id', $providerOffer->id)->select('id'));
        }

        return $q->limit(200)->get();
    }

    private function apply(LabourChange $c): void
    {
        $as = LabourAssignment::query()->lockForUpdate()->find($c->assignment_id);
        if ($as->released_at !== null) {
            throw new DomainException('labour.assignment_closed', 409);
        }
        try {
            DB::transaction(function () use ($c, $as) {
                if ($c->kind === 'extension') {
                    $as->forceFill(['end_date' => $c->new_end_date->toDateString()])->save();

                    return;
                }
                // replacement: the old worker stops the day before; the new one takes the same skill and rate to the end.
                $from = $c->from_date->toDateString();
                $end = $as->end_date->toDateString();
                $this->shorten($as, $from, 'replaced');
                $new = new LabourAssignment;
                $new->forceFill(['request_id' => $as->request_id, 'offer_id' => $as->offer_id, 'worker_id' => $c->new_worker_id, 'skill' => $as->skill,
                    'day_rate' => $as->day_rate, 'overtime_rate' => LabourWorker::query()->find($c->new_worker_id)?->overtime_rate ?? $as->overtime_rate,
                    'start_date' => $from, 'end_date' => $end])->save();
                $c->forceFill(['new_assignment_id' => $new->id]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new DomainException('labour.worker_busy', 409);
            }
            throw $e;
        }
    }

    /** End a commitment the day before $from (or release it when $from is its first day). Days already recorded stay. */
    private function shorten(LabourAssignment $as, string $from, string $reason): void
    {
        if (LabourAttendance::query()->where('assignment_id', $as->id)->where('work_date', '>=', $from)->exists()) {
            throw new DomainException('labour.attendance_after_date', 409);
        }
        if ($from <= $as->start_date->toDateString()) {
            $as->forceFill(['released_at' => now(), 'release_reason' => mb_substr($reason, 0, 300)])->save();
        } else {
            $as->forceFill(['end_date' => Carbon::parse($from)->subDay()->toDateString()])->save();
        }
    }

    // ------------------------------------------------------------------ safety incidents

    /** @param array{kind: string, occurred_on: string, description: string, action_taken?: ?string} $d */
    public function reportIncident(User $user, Actor $actor, string $requestId, array $d): LabourIncident
    {
        [$r, $side, $otherIds] = $this->party($user, $actor, $requestId, false);   // a suspended account can still report a safety incident
        $day = (string) $d['occurred_on'];
        if ($day > now('Asia/Colombo')->toDateString() || $day < $r->start_date->toDateString()) {
            throw new DomainException('labour.invalid_dates', 422);
        }
        $i = new LabourIncident;
        $i->forceFill(['request_id' => $r->id, 'reported_by_actor_id' => $actor->id, 'reported_by_user_id' => $user->id, 'side' => $side, 'kind' => $d['kind'],
            'occurred_on' => $day, 'description' => trim($d['description']), 'action_taken' => isset($d['action_taken']) && trim((string) $d['action_taken']) !== '' ? trim((string) $d['action_taken']) : null,
            'created_at' => now()])->save();
        $this->audit->record('labour.incident_reported', $user, $i, ['kind' => $i->kind]);
        $this->notifications->notifyMany($otherIds, 'labour_update', $this->label($r));

        return $i;
    }

    /** @return Collection<int, LabourIncident> */
    public function incidents(User $user, Actor $actor, string $requestId): Collection
    {
        [$r] = $this->party($user, $actor, $requestId, false);

        return LabourIncident::query()->where('request_id', $r->id)->latest('created_at')->get();
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0: LabourAssignment, 1: LabourRequest, 2: LabourOffer, 3: string} */
    private function assignmentFor(User $user, Actor $actor, string $assignmentId, bool $mutating): array
    {
        $as = LabourAssignment::query()->find($assignmentId) ?? throw new DomainException('not_found', 404);
        $r = LabourRequest::query()->find($as->request_id);
        $o = LabourOffer::query()->find($as->offer_id);
        if ($o === null || $o->status !== 'accepted') {
            throw new DomainException('not_found', 404);
        }
        if ($actor->id === $r->customer_actor_id) {
            $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards, $mutating);

            return [$as, $r, $o, 'customer'];
        }
        if ($actor->id === $o->provider_actor_id) {
            $this->access->authorize($user, $actor, OrgAbility::UpdateDeliveries, $mutating);
            $role = $actor->roles()->where('role', Role::LabourProvider->value)->where('status', ActorRole::STATUS_ACTIVE)->exists();
            if (! $role) {
                throw new DomainException('labour.not_verified', 403);
            }

            return [$as, $r, $o, 'provider'];
        }
        throw new DomainException('not_found', 404);
    }

    /** @return array{0: LabourRequest, 1: string, 2: list<string>} request, side and the other parties */
    private function party(User $user, Actor $actor, string $requestId, bool $mutating = true): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, $mutating);
        $r = LabourRequest::query()->find($requestId) ?? throw new DomainException('not_found', 404);
        $providers = LabourOffer::query()->where('request_id', $r->id)->where('status', 'accepted')->pluck('provider_actor_id')->all();
        if ($actor->id === $r->customer_actor_id) {
            if ($providers === []) {
                throw new DomainException('labour.not_started', 409);
            }

            return [$r, 'customer', $providers];
        }
        if (in_array($actor->id, $providers, true)) {
            return [$r, 'provider', [$r->customer_actor_id]];
        }
        throw new DomainException('not_found', 404);
    }

    private function label(LabourRequest $r): array
    {
        return ['request_id' => $r->id, 'number' => $r->number, 'title' => mb_substr($r->title, 0, 80)];
    }
}
