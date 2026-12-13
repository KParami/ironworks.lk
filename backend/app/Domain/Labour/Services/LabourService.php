<?php

namespace App\Domain\Labour\Services;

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
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourCheckLocation;
use App\Domain\Labour\Models\LabourMessage;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourOfferWorker;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Models\LabourWorker;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Labour supply, part 1 (IW-092, FR-LAB-01…08).
 *  Provider: worker records (no NIC/phone), offers naming workers and day rates, daily attendance.
 *  Customer: request skills × quantity for dates, compare offers, accept one — every named worker is committed for the
 *  dates and the database refuses overlapping commitments of the same worker. Customer confirms or disputes each
 *  attendance day and approves overtime. Timesheets use confirmed days only.
 *  Payment for labour is between customer and provider; employment classification and labour-law duties need legal
 *  review (FR-LAB-08) — the module stays off until the owner decides.
 */
class LabourService
{
    /** Day fraction counted for each attendance state. */
    /** What a customer can provide on site (IW-100, FR-LAB-03). */
    public const PROVIDES = ['transport', 'meals', 'accommodation'];

    /** Offline entries older than this are refused: the device must sync within a week. */
    public const OFFLINE_MAX_DAYS = 7;

    public const DAY_SHARE = ['present' => 1000, 'late' => 1000, 'left_early' => 1000, 'half_day' => 500, 'absent' => 0];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ provider: workers

    /** @param array<string, mixed> $data */
    public function saveWorker(User $user, Actor $actor, ?string $id, array $data): LabourWorker
    {
        $this->provider($user, $actor, OrgAbility::EditProfile, false);
        $skills = $this->skills($data['skills'] ?? []);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district']])) {
            throw new DomainException('labour.invalid_district', 422);
        }
        if ($id === null && LabourWorker::query()->where('actor_id', $actor->id)->count() >= 500) {
            throw new DomainException('labour.too_many_workers', 409);
        }
        $w = $id === null ? new LabourWorker : $this->ownWorker($actor, $id);
        $w->forceFill(['actor_id' => $actor->id, 'name' => trim((string) $data['name']), 'skills' => $skills,
            'experience_years' => (int) ($data['experience_years'] ?? 0), 'district' => $data['district'],
            'day_rate' => Money::fromCents(Money::toCents((string) $data['day_rate'])),
            'overtime_rate' => ($data['overtime_rate'] ?? null) === null || $data['overtime_rate'] === '' ? null : Money::fromCents(Money::toCents((string) $data['overtime_rate'])),
            'notes' => $this->nullable($data['notes'] ?? null), 'active' => (bool) ($data['active'] ?? true),
            'certificates' => $this->certificates($data['certificates'] ?? []), 'work_radius_km' => $data['work_radius_km'] ?? null,
            'shift' => $data['shift'] ?? 'any', 'available_from' => $this->nullable($data['available_from'] ?? null)])->save();
        $this->audit->record($id === null ? 'labour_worker.created' : 'labour_worker.updated', $user, $w, []);

        return $w;
    }

    /** @return Collection<int, LabourWorker> */
    public function workers(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return LabourWorker::query()->where('actor_id', $actor->id)->orderBy('name')->limit(500)->get();
    }

    // ------------------------------------------------------------------ customer: requests

    /** @param array<string, mixed> $data */
    public function createRequest(User $user, Actor $actor, array $data): LabourRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district']])) {
            throw new DomainException('labour.invalid_district', 422);
        }
        $positions = [];
        foreach ($data['positions'] as $p) {
            $code = $this->skills([$p['skill']])[0];
            if (isset($positions[$code])) {
                throw new DomainException('labour.duplicate_skill', 422);
            }
            $positions[$code] = ['skill' => $code, 'quantity' => (int) $p['quantity']];
        }
        $start = Carbon::parse($data['start_date'], 'Asia/Colombo')->startOfDay();
        $end = Carbon::parse($data['end_date'], 'Asia/Colombo')->startOfDay();
        $today = today('Asia/Colombo');
        if ($start->lt($today) || $end->lt($start) || $start->gt($today->copy()->addYear()) || $start->diffInDays($end) > 365) {
            throw new DomainException('labour.invalid_dates', 422);
        }

        return DB::transaction(function () use ($user, $actor, $data, $positions, $start, $end) {
            Actor::query()->whereKey($actor->id)->lockForUpdate()->first();
            if (LabourRequest::query()->where('customer_actor_id', $actor->id)->where('status', 'open')->count() >= (int) $this->setting('labour.max_open_requests')) {
                throw new DomainException('labour.too_many_open', 409);
            }
            $expires = now()->addDays((int) $this->setting('labour.request_days'));
            // Offers stay possible until the end of the first work day (Colombo time).
            $startAt = $start->copy()->addDay()->setTimezone('UTC');
            $r = new LabourRequest;
            $r->forceFill([
                'number' => 'LAB-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)),
                'customer_actor_id' => $actor->id, 'created_by_user_id' => $user->id, 'title' => trim((string) $data['title']),
                'description' => trim((string) $data['description']), 'source_locale' => $data['source_locale'] ?? app()->getLocale(),
                'positions' => array_values($positions), 'district' => $data['district'], 'area' => $this->nullable($data['area'] ?? null),
                'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'hours' => trim((string) $data['hours']),
                'facilities' => $this->nullable($data['facilities'] ?? null), 'safety' => $this->nullable($data['safety'] ?? null),
                'budget_day_rate' => ($data['budget_day_rate'] ?? null) === null || $data['budget_day_rate'] === '' ? null : Money::fromCents(Money::toCents((string) $data['budget_day_rate'])),
                'status' => 'open', 'expires_at' => $expires->lt($startAt) ? $expires : $startAt,
                'shift' => $data['shift'] ?? 'day', 'urgent' => (bool) ($data['urgent'] ?? false), 'long_term' => (bool) ($data['long_term'] ?? false),
                'qualifications' => $this->nullable($data['qualifications'] ?? null),
                'provides' => array_values(array_intersect(self::PROVIDES, (array) ($data['provides'] ?? []))),
            ])->save();
            $this->audit->record('labour.requested', $user, $r, ['positions' => count($positions)]);
            // Tell providers who have an active worker with one of these skills in the same district.
            $skills = array_keys($positions);
            $providers = LabourWorker::query()->where('active', true)->where('district', $r->district)
                ->where(fn ($q) => $q->whereNull('available_from')->orWhere('available_from', '<=', $r->end_date->toDateString()))
                ->where(fn ($q) => collect($skills)->each(fn ($s) => $q->orWhereJsonContains('skills', $s)))
                ->where('actor_id', '!=', $actor->id)->distinct()->limit(50)->pluck('actor_id');
            foreach ($providers as $p) {
                $this->notifications->notify($p, 'labour_request', $this->label($r));
            }

            return $r;
        });
    }

    /** @return Collection<int, LabourRequest> */
    public function myRequests(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return LabourRequest::query()->withCount(['offers' => fn ($q) => $q->where('status', '!=', 'withdrawn')])
            ->where('customer_actor_id', $actor->id)->latest()->limit(200)->get();
    }

    public function ownRequest(User $user, Actor $actor, string $id): LabourRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return LabourRequest::query()->where('customer_actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    public function cancelRequest(User $user, Actor $actor, string $id): LabourRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);

        return DB::transaction(function () use ($user, $actor, $id) {
            $r = LabourRequest::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if ($r->status !== 'open') {
                throw new DomainException('labour.not_open', 409);
            }
            if (LabourOffer::query()->where('request_id', $r->id)->where('status', 'accepted')->exists()) {
                throw new DomainException('labour.has_accepted', 409);   // finish hiring instead; committed workers are not dropped silently
            }
            $r->forceFill(['status' => 'cancelled'])->save();
            LabourOffer::query()->where('request_id', $r->id)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
            $this->audit->record('labour.cancelled', $user, $r, []);

            return $r;
        });
    }

    /**
     * Accept an offer: every named worker is committed for the dates (the database refuses overlaps). Partial
     * fulfilment (FR-LAB-04): with $keepOpen the request stays open for more offers until every skill's quantity is
     * filled; otherwise, or once filled, it is awarded and the remaining offers are declined.
     */
    public function acceptOffer(User $user, Actor $actor, string $offerId, bool $keepOpen = false): LabourOffer
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $offerId, $keepOpen) {
            $o = LabourOffer::query()->with('workers.worker')->lockForUpdate()->find($offerId) ?? throw new DomainException('not_found', 404);
            $r = LabourRequest::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($o->request_id) ?? throw new DomainException('not_found', 404);
            if ($r->status !== 'open' || $o->status !== 'active' || $o->valid_until->toDateString() < today('Asia/Colombo')->toDateString()) {
                throw new DomainException('labour.not_open', 409);
            }
            $remaining = $this->remaining($r);
            $offered = $o->workers->countBy('skill');
            foreach ($offered as $skill => $n) {
                if ($n > ($remaining[$skill] ?? 0)) {
                    throw new DomainException('labour.over_filled', 409);
                }
            }
            try {
                DB::transaction(function () use ($o, $r) {
                    foreach ($o->workers as $ow) {
                        (new LabourAssignment)->forceFill(['request_id' => $r->id, 'offer_id' => $o->id, 'worker_id' => $ow->worker_id, 'skill' => $ow->skill,
                            'day_rate' => $ow->day_rate, 'overtime_rate' => $ow->worker->overtime_rate,
                            'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString()])->save();
                    }
                });
            } catch (QueryException $e) {
                if (($e->errorInfo[0] ?? null) === '23P01') {
                    throw new DomainException('labour.worker_busy', 409);
                }
                throw $e;
            }
            $o->forceFill(['status' => 'accepted'])->save();
            $full = collect($this->remaining($r))->every(fn (int $n) => $n === 0);
            if ($full || ! $keepOpen) {
                $this->award($r);
            }
            $this->audit->record('labour.offer_accepted', $user, $o, ['request' => $r->number, 'workers' => $o->workers->count(), 'keep_open' => $keepOpen && ! $full]);
            $this->notifications->notify($o->provider_actor_id, 'labour_update', $this->label($r));

            return $o;
        });
    }

    /** Stop looking for more workers after a partial fulfilment: the request is awarded with what was accepted. */
    public function finishHiring(User $user, Actor $actor, string $id): LabourRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $id) {
            $r = LabourRequest::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if ($r->status !== 'open' || ! LabourOffer::query()->where('request_id', $r->id)->where('status', 'accepted')->exists()) {
                throw new DomainException('labour.not_open', 409);
            }
            $this->award($r);
            $this->audit->record('labour.hiring_finished', $user, $r, []);

            return $r;
        });
    }

    /**
     * Workers still needed per skill (quantity minus live commitments).
     *
     * @return array<string, int>
     */
    public function remaining(LabourRequest $r): array
    {
        $filled = LabourAssignment::query()->where('request_id', $r->id)->whereNull('released_at')
            ->whereIn('offer_id', LabourOffer::query()->where('request_id', $r->id)->where('status', 'accepted')->select('id'))
            ->where('end_date', '>=', $r->end_date->toDateString())   // a replaced worker's shortened commitment no longer fills the place
            ->selectRaw('skill, count(DISTINCT worker_id) AS n')->groupBy('skill')->pluck('n', 'skill');
        $out = [];
        foreach ($r->positions as $p) {
            $out[$p['skill']] = max(0, (int) $p['quantity'] - (int) ($filled[$p['skill']] ?? 0));
        }

        return $out;
    }

    private function award(LabourRequest $r): void
    {
        $r->forceFill(['status' => 'awarded'])->save();
        $declined = LabourOffer::query()->where('request_id', $r->id)->where('status', 'active')->pluck('provider_actor_id')->all();
        LabourOffer::query()->where('request_id', $r->id)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
        if ($declined !== []) {
            $this->notifications->notifyMany($declined, 'labour_update', $this->label($r));
        }
    }

    /** Customer confirms or disputes one attendance day; overtime counts only when approved here. */
    public function reviewAttendance(User $user, Actor $actor, string $attendanceId, bool $confirm, bool $approveOvertime, ?string $note): LabourAttendance
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $attendanceId, $confirm, $approveOvertime, $note) {
            $a = LabourAttendance::query()->lockForUpdate()->find($attendanceId) ?? throw new DomainException('not_found', 404);
            $as = LabourAssignment::query()->find($a->assignment_id);
            $r = LabourRequest::query()->where('customer_actor_id', $actor->id)->find($as?->request_id) ?? throw new DomainException('not_found', 404);
            if ($a->review !== 'pending') {
                throw new DomainException('labour.already_reviewed', 409);
            }
            if (! $confirm && trim((string) $note) === '') {
                throw new DomainException('labour.reason_required', 422);
            }
            $a->forceFill(['review' => $confirm ? 'confirmed' : 'disputed', 'customer_note' => $this->nullable($note),
                'overtime_approved' => $confirm && $approveOvertime && (float) $a->overtime_hours > 0])->save();
            $this->audit->record($confirm ? 'labour.attendance_confirmed' : 'labour.attendance_disputed', $user, $a, ['request' => $r->number]);
            $o = LabourOffer::query()->find($as->offer_id);
            $this->notifications->notify($o->provider_actor_id, 'labour_update', $this->label($r));

            return $a;
        });
    }

    // ------------------------------------------------------------------ provider: feed, offers, attendance

    /** Open requests needing a skill one of my active workers has. */
    public function feed(User $user, Actor $actor, ?string $district): Collection
    {
        $this->provider($user, $actor, OrgAbility::ViewActivity, false);
        $skills = LabourWorker::query()->where('actor_id', $actor->id)->where('active', true)->pluck('skills')->flatten()->unique()->values()->all();
        if ($skills === []) {
            return collect();
        }

        return LabourRequest::query()->where('status', 'open')->whereNull('hidden_at')->where('expires_at', '>', now())
            ->where('customer_actor_id', '!=', $actor->id)
            ->when($district !== null, fn ($q) => $q->where('district', $district))
            ->where(fn ($q) => collect($skills)->each(fn ($s) => $q->orWhereRaw('positions @> ?::jsonb', [json_encode([['skill' => $s]])])))
            ->orderByDesc('urgent')->orderBy('start_date')->limit(100)->get();
    }

    public function requestForProvider(User $user, Actor $actor, string $id): LabourRequest
    {
        $this->provider($user, $actor, OrgAbility::ViewActivity, false);
        $r = LabourRequest::query()->whereNull('hidden_at')->where('customer_actor_id', '!=', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
        $mine = LabourOffer::query()->where('request_id', $r->id)->where('provider_actor_id', $actor->id)->exists();
        if ($r->status !== 'open' && ! $mine) {
            throw new DomainException('not_found', 404);
        }

        return $r;
    }

    /** @param array{workers: list<array{worker_id: string, skill: string, day_rate: string}>, terms?: ?string, valid_until: string} $data */
    public function submitOffer(User $user, Actor $actor, string $requestId, array $data): LabourOffer
    {
        $this->provider($user, $actor, OrgAbility::SubmitQuotes, true);

        return DB::transaction(function () use ($user, $actor, $requestId, $data) {
            $r = LabourRequest::query()->whereNull('hidden_at')->lockForUpdate()->find($requestId) ?? throw new DomainException('not_found', 404);
            if ($r->status !== 'open' || $r->expires_at->isPast() || $r->customer_actor_id === $actor->id) {
                throw new DomainException('labour.not_open', 409);
            }
            SafetyService::guard($actor->id, $r->customer_actor_id);
            $valid = Carbon::parse($data['valid_until'], 'Asia/Colombo');
            if ($valid->toDateString() < today('Asia/Colombo')->toDateString() || $valid->toDateString() > $r->end_date->toDateString()) {
                throw new DomainException('labour.invalid_dates', 422);
            }
            $wanted = collect($this->remaining($r));
            $count = [];
            $lines = [];
            $dayCents = 0;
            foreach ($data['workers'] as $line) {
                $w = LabourWorker::query()->where('actor_id', $actor->id)->where('active', true)->find($line['worker_id']) ?? throw new DomainException('labour.invalid_worker', 422);
                $skill = $line['skill'];
                if (! in_array($skill, $w->skills, true) || ! $wanted->has($skill) || isset($lines[$w->id])) {
                    throw new DomainException('labour.invalid_worker', 422);
                }
                $count[$skill] = ($count[$skill] ?? 0) + 1;
                if ($count[$skill] > $wanted[$skill]) {
                    throw new DomainException('labour.too_many_workers_for_skill', 422);
                }
                // A worker who is only free after the first work day cannot be offered for the whole request.
                if ($w->available_from !== null && $w->available_from->toDateString() > $r->start_date->toDateString()) {
                    throw new DomainException('labour.worker_unavailable', 409);
                }
                $busy = LabourAssignment::query()->where('worker_id', $w->id)->whereNull('released_at')
                    ->where('start_date', '<=', $r->end_date->toDateString())->where('end_date', '>=', $r->start_date->toDateString())->exists();
                if ($busy) {
                    throw new DomainException('labour.worker_busy', 409);
                }
                $rate = Money::toCents((string) $line['day_rate']);
                $dayCents += $rate;
                $lines[$w->id] = ['worker_id' => $w->id, 'skill' => $skill, 'day_rate' => Money::fromCents($rate)];
            }
            $days = $r->start_date->diffInDays($r->end_date) + 1;
            $o = LabourOffer::query()->where('request_id', $r->id)->where('provider_actor_id', $actor->id)->first();
            if ($o !== null && $o->status !== 'active' && $o->status !== 'withdrawn') {
                throw new DomainException('labour.not_open', 409);
            }
            $o ??= new LabourOffer;
            $o->forceFill(['request_id' => $r->id, 'provider_actor_id' => $actor->id, 'created_by_user_id' => $user->id,
                'day_total' => Money::fromCents($dayCents), 'total' => Money::fromCents($dayCents * (int) $days),
                'terms' => $this->nullable($data['terms'] ?? null), 'valid_until' => $valid->toDateString(), 'status' => 'active'])->save();
            LabourOfferWorker::query()->where('offer_id', $o->id)->delete();
            foreach ($lines as $l) {
                (new LabourOfferWorker)->forceFill($l + ['offer_id' => $o->id])->save();
            }
            $this->audit->record('labour.offered', $user, $o, ['request' => $r->number, 'workers' => count($lines)]);
            $this->notifications->notify($r->customer_actor_id, 'labour_offer', $this->label($r));

            return $o->load('workers.worker');
        });
    }

    public function withdrawOffer(User $user, Actor $actor, string $offerId): LabourOffer
    {
        $this->provider($user, $actor, OrgAbility::SubmitQuotes, false);
        $o = LabourOffer::query()->where('provider_actor_id', $actor->id)->find($offerId) ?? throw new DomainException('not_found', 404);
        if ($o->status !== 'active') {
            throw new DomainException('labour.not_open', 409);
        }
        $o->forceFill(['status' => 'withdrawn'])->save();
        $this->audit->record('labour.offer_withdrawn', $user, $o, []);

        return $o;
    }

    /** @return Collection<int, LabourOffer> */
    public function myOffers(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return LabourOffer::query()->with(['request', 'workers.worker'])->where('provider_actor_id', $actor->id)->latest()->limit(200)->get();
    }

    /** @param array{work_date: string, status: string, check_in?: ?string, check_out?: ?string, overtime_hours?: ?string, note?: ?string} $data */
    public function recordAttendance(User $user, Actor $actor, string $assignmentId, array $data): LabourAttendance
    {
        $this->provider($user, $actor, OrgAbility::UpdateDeliveries, false);
        // A day confirmed with the customer's site code (FR-LAB-05). Checked before the write so failed attempts count.
        $verified = false;
        if (trim((string) ($data['site_code'] ?? '')) !== '') {
            $as0 = LabourAssignment::query()->find($assignmentId);
            if ($as0 === null || ! LabourOffer::query()->where('provider_actor_id', $actor->id)->whereKey($as0->offer_id)->exists()) {
                throw new DomainException('not_found', 404);
            }
            $verified = app(LabourChangeService::class)->checkSiteCode($as0->request_id, Carbon::parse($data['work_date'], 'Asia/Colombo')->toDateString(), (string) $data['site_code']);
        }

        [$deviceAt, $location] = $this->deviceFields($data);

        return DB::transaction(function () use ($user, $actor, $assignmentId, $data, $verified, $deviceAt, $location) {
            $as = LabourAssignment::query()->find($assignmentId);
            $o = $as === null ? null : LabourOffer::query()->where('provider_actor_id', $actor->id)->find($as->offer_id);
            if ($o === null) {
                throw new DomainException('not_found', 404);
            }
            $day = Carbon::parse($data['work_date'], 'Asia/Colombo')->startOfDay();
            $d = $day->toDateString();
            if ($d < $as->start_date->toDateString() || $d > $as->end_date->toDateString() || $d > today('Asia/Colombo')->toDateString() || $as->released_at !== null) {
                throw new DomainException('labour.invalid_dates', 422);
            }
            // Offline entries are recorded on or after the work day; a location is from the work day itself.
            if (($deviceAt !== null && $deviceAt->copy()->setTimezone('Asia/Colombo')->toDateString() < $d)
                || ($location !== null && $location['captured_at']->copy()->setTimezone('Asia/Colombo')->toDateString() !== $d)) {
                throw new DomainException('labour.device_time', 422);
            }
            $values = ['status' => $data['status'], 'check_in' => $this->nullable($data['check_in'] ?? null), 'check_out' => $this->nullable($data['check_out'] ?? null),
                'overtime_hours' => $this->nullable($data['overtime_hours'] ?? null) ?? '0', 'note' => $this->nullable($data['note'] ?? null),
                'site_code_verified' => $verified, 'recorded_offline' => $deviceAt !== null, 'device_recorded_at' => $deviceAt, 'location_recorded' => $location !== null];
            $a = LabourAttendance::query()->where('assignment_id', $as->id)->where('work_date', $day->toDateString())->lockForUpdate()->first();
            if ($a === null) {
                $a = new LabourAttendance;
                $a->forceFill($values + ['assignment_id' => $as->id, 'work_date' => $day->toDateString(), 'recorded_by_user_id' => $user->id,
                    'review' => 'pending', 'revision' => 1, 'history' => []])->save();
            } else {
                if ($a->review === 'confirmed') {
                    throw new DomainException('labour.attendance_locked', 409);
                }
                // Keep every earlier version: edits never erase what was first recorded (FR-LAB-06).
                $history = $a->history ?? [];
                $history[] = ['revision' => $a->revision, 'status' => $a->status, 'check_in' => $a->check_in, 'check_out' => $a->check_out,
                    'overtime_hours' => (string) $a->overtime_hours, 'note' => $a->note, 'review' => $a->review, 'customer_note' => $a->customer_note,
                    'site_code_verified' => $a->site_code_verified, 'recorded_offline' => $a->recorded_offline, 'location_recorded' => $a->location_recorded,
                    'at' => $a->updated_at->utc()->toIso8601ZuluString()];
                $a->forceFill($values + ['history' => $history, 'revision' => $a->revision + 1, 'review' => 'pending', 'customer_note' => null,
                    'overtime_approved' => false, 'recorded_by_user_id' => $user->id])->save();
            }
            // A location belongs to one recording: an edit replaces it, or removes it when none is sent.
            LabourCheckLocation::query()->where('attendance_id', $a->id)->delete();
            if ($location !== null) {
                (new LabourCheckLocation)->forceFill(['attendance_id' => $a->id, 'lat' => $location['lat'], 'lng' => $location['lng'],
                    'accuracy_m' => $location['accuracy_m'], 'captured_at' => $location['captured_at'], 'consented_by_user_id' => $user->id])->save();
            }
            $r = LabourRequest::query()->find($as->request_id);
            $this->notifications->notify($r->customer_actor_id, 'labour_update', $this->label($r));

            return $a->load('location');
        });
    }

    // ------------------------------------------------------------------ both sides

    /** The request with offers (customer) or with my offer only (provider). */
    public function offersFor(User $user, Actor $actor, LabourRequest $r): Collection
    {
        $q = LabourOffer::query()->with('workers.worker')->where('request_id', $r->id)->where('status', '!=', 'withdrawn');
        if ($r->customer_actor_id !== $actor->id) {
            $q->where('provider_actor_id', $actor->id);
        }

        return $q->orderBy('day_total')->get();
    }

    /**
     * Assignments and attendance of a request: the customer sees all; an accepted provider sees only its own workers.
     *
     * @return array{0: LabourRequest, 1: ?LabourOffer, 2: Collection<int, LabourAssignment>, 3: Collection<int, LabourOffer>}
     */
    public function work(User $user, Actor $actor, string $requestId): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $r = LabourRequest::query()->find($requestId) ?? throw new DomainException('not_found', 404);
        $accepted = LabourOffer::query()->where('request_id', $r->id)->where('status', 'accepted')->orderBy('updated_at')->get();
        $customer = $actor->id === $r->customer_actor_id;
        $mine = $accepted->firstWhere('provider_actor_id', $actor->id);
        if (! $customer && $mine === null) {
            throw new DomainException('not_found', 404);
        }
        $assignments = LabourAssignment::query()->with(['worker', 'attendance' => fn ($q) => $q->with('location')->orderBy('work_date')])->where('request_id', $r->id)
            ->when(! $customer, fn ($q) => $q->where('offer_id', $mine->id))->orderBy('start_date')->get();

        return [$r, $customer ? $accepted->first() : $mine, $assignments, $customer ? $accepted : collect([$mine])];
    }

    /**
     * Timesheet from confirmed days and approved overtime only (FR-LAB-08), per worker and per week (Monday start) and month.
     * Period amounts are differences of the running, rounded worker amount, so periods always add up to the worker totals.
     */
    public function timesheet(Collection $assignments): array
    {
        $rows = [];
        $total = 0;
        $periods = ['week' => [], 'month' => []];
        foreach ($assignments as $as) {
            $rate = Money::toCents((string) $as->day_rate);
            $otRate = $as->overtime_rate === null ? null : Money::toCents((string) $as->overtime_rate);
            $milliDays = 0;
            $otCenti = 0;
            $pending = 0;
            $disputed = 0;
            $before = 0;
            foreach ($as->attendance->sortBy(fn ($a) => $a->work_date->toDateString()) as $a) {
                if ($a->review === 'confirmed') {
                    $share = self::DAY_SHARE[$a->status];
                    $ot = $a->overtime_approved ? (int) round(((float) $a->overtime_hours) * 100) : 0;
                    $milliDays += $share;
                    $otCenti += $ot;
                    $now = $this->amount($rate, $otRate, $milliDays, $otCenti);
                    foreach (['week' => $a->work_date->copy()->startOfWeek(Carbon::MONDAY)->toDateString(), 'month' => $a->work_date->format('Y-m')] as $kind => $key) {
                        $p = $periods[$kind][$key] ?? ['period' => $key, 'milli' => 0, 'ot' => 0, 'cents' => 0];
                        $p['milli'] += $share;
                        $p['ot'] += $ot;
                        $p['cents'] += $now - $before;
                        $periods[$kind][$key] = $p;
                    }
                    $before = $now;
                } elseif ($a->review === 'pending') {
                    $pending++;
                } else {
                    $disputed++;
                }
            }
            $amount = $this->amount($rate, $otRate, $milliDays, $otCenti);
            $total += $amount;
            $rows[] = ['assignment_id' => $as->id, 'worker' => $as->worker->name, 'skill' => $as->skill, 'day_rate' => $as->day_rate,
                'overtime_rate' => $as->overtime_rate, 'days' => $this->trim3($milliDays / 1000),
                'overtime_hours' => rtrim(rtrim(number_format($otCenti / 100, 2, '.', ''), '0'), '.'), 'amount' => Money::fromCents($amount),
                'pending_days' => $pending, 'disputed_days' => $disputed];
        }
        $out = fn (array $list) => collect($list)->sortKeys()->map(fn ($p) => ['period' => $p['period'], 'days' => $this->trim3($p['milli'] / 1000),
            'overtime_hours' => rtrim(rtrim(number_format($p['ot'] / 100, 2, '.', ''), '0'), '.'), 'amount' => Money::fromCents($p['cents'])])->values()->all();

        return ['rows' => $rows, 'total' => Money::fromCents($total), 'weeks' => $out($periods['week']), 'months' => $out($periods['month'])];
    }

    private function amount(int $rate, ?int $otRate, int $milliDays, int $otCenti): int
    {
        return intdiv($rate * $milliDays + 500, 1000) + ($otRate === null ? 0 : intdiv($otRate * $otCenti + 50, 100));
    }

    private function trim3(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }

    /** Deletes consented check-in locations older than the retention setting (FR-LAB-05). */
    public function purgeLocations(): int
    {
        $days = (int) $this->setting('labour.location_retention_days');

        return LabourCheckLocation::query()->where('created_at', '<', now()->subDays($days))->delete();
    }

    /**
     * Offline device time and consented location, checked before any write. Never invented by the server: without a
     * device time the entry counts as online; without consent a location is refused, never stored.
     *
     * @return array{0: ?Carbon, 1: ?array{lat: string, lng: string, accuracy_m: int, captured_at: Carbon}}
     */
    private function deviceFields(array $data): array
    {
        $deviceAt = null;
        if (($data['device_recorded_at'] ?? null) !== null) {
            $deviceAt = Carbon::parse($data['device_recorded_at'])->utc();
            if ($deviceAt->gt(now()->addMinutes(5)) || $deviceAt->lt(now()->subDays(self::OFFLINE_MAX_DAYS))) {
                throw new DomainException('labour.device_time', 422);
            }
        }
        $location = null;
        if (($data['location'] ?? null) !== null) {
            if (($data['location_consent'] ?? false) !== true) {
                throw new DomainException('labour.location_consent', 422);
            }
            $lat = round((float) $data['location']['lat'], 4);
            $lng = round((float) $data['location']['lng'], 4);
            if ($lat < 5.7 || $lat > 10.0 || $lng < 79.4 || $lng > 82.1) {
                throw new DomainException('labour.location_outside', 422);
            }
            $at = Carbon::parse($data['location']['captured_at'])->utc();
            if ($at->gt(now()->addMinutes(5)) || $at->lt(now()->subDays(self::OFFLINE_MAX_DAYS))) {
                throw new DomainException('labour.device_time', 422);
            }
            $location = ['lat' => number_format($lat, 4, '.', ''), 'lng' => number_format($lng, 4, '.', ''), 'accuracy_m' => (int) $data['location']['accuracy_m'], 'captured_at' => $at];
        }

        return [$deviceAt, $location];
    }

    /** @return list<array{name: string, issuer: ?string, expires_on: ?string}> */
    private function certificates(array $list): array
    {
        return collect($list)->take(10)->map(fn ($c) => ['name' => trim((string) $c['name']), 'issuer' => $this->nullable($c['issuer'] ?? null),
            'expires_on' => $this->nullable($c['expires_on'] ?? null)])->values()->all();
    }

    /** @return Collection<int, LabourMessage> */
    public function messages(User $user, Actor $actor, string $offerId): Collection
    {
        $o = $this->offerParticipant($user, $actor, $offerId);
        LabourMessage::query()->where('offer_id', $o->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

        return LabourMessage::query()->where('offer_id', $o->id)->orderBy('created_at')->limit(500)->get();
    }

    public function send(User $user, Actor $actor, string $offerId, string $body): LabourMessage
    {
        $o = $this->offerParticipant($user, $actor, $offerId);
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity);
        $r0 = LabourRequest::query()->find($o->request_id);
        SafetyService::guard($actor->id, $actor->id === $o->provider_actor_id ? $r0?->customer_actor_id : $o->provider_actor_id);
        $m = new LabourMessage;
        $m->forceFill(['offer_id' => $o->id, 'sender_actor_id' => $actor->id, 'sender_user_id' => $user->id, 'body' => trim($body)])->save();
        $r = LabourRequest::query()->find($o->request_id);
        $this->notifications->notify($actor->id === $o->provider_actor_id ? $r->customer_actor_id : $o->provider_actor_id, 'labour_message', $this->label($r), 'l:'.$o->id);

        return $m;
    }

    // ------------------------------------------------------------------ staff and housekeeping

    public function hideRequest(StaffUser $staff, string $id, ?string $reason): LabourRequest
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $r = LabourRequest::query()->find($id) ?? throw new DomainException('not_found', 404);
        $hide = $reason !== null && trim($reason) !== '';
        $r->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_reason' => $hide ? trim($reason) : null])->save();
        $this->audit->record($hide ? 'labour.request_hidden' : 'labour.request_unhidden', $staff, $r, []);

        return $r;
    }

    public function expire(): int
    {
        $ids = LabourRequest::query()->where('status', 'open')->where('expires_at', '<=', now())->pluck('id');
        LabourOffer::query()->whereIn('request_id', $ids)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
        // A partly filled request keeps what was accepted.
        $partial = LabourOffer::query()->whereIn('request_id', $ids)->where('status', 'accepted')->distinct()->pluck('request_id');
        LabourRequest::query()->whereIn('id', $partial)->update(['status' => 'awarded', 'updated_at' => now()]);

        return LabourRequest::query()->whereIn('id', $ids->diff($partial))->update(['status' => 'expired', 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ internals

    private function provider(User $user, Actor $actor, OrgAbility $ability, bool $needsVerified): void
    {
        $this->access->authorize($user, $actor, $ability, $ability !== OrgAbility::ViewActivity);
        $role = $actor->roles()->where('role', Role::LabourProvider->value)->first();
        if ($role === null || ! in_array($role->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true)) {
            throw new DomainException('labour.not_provider', 403);
        }
        if ($needsVerified && $role->status !== ActorRole::STATUS_ACTIVE) {
            throw new DomainException('labour.not_verified', 403);
        }
    }

    /** @param list<string> $codes @return list<string> */
    private function skills(array $codes): array
    {
        $codes = array_values(array_unique(array_map('strval', $codes)));
        if ($codes === [] || count($codes) > 10) {
            throw new DomainException('labour.invalid_skill', 422);
        }
        $found = Category::query()->whereIn('code', $codes)->where('level', 'leaf')->where('enabled', true)->where('module', 'labour')->count();
        if ($found !== count($codes)) {
            throw new DomainException('labour.invalid_skill', 422);
        }

        return $codes;
    }

    private function ownWorker(Actor $actor, string $id): LabourWorker
    {
        return LabourWorker::query()->where('actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    private function offerParticipant(User $user, Actor $actor, string $offerId): LabourOffer
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $o = LabourOffer::query()->find($offerId);
        $r = $o === null ? null : LabourRequest::query()->find($o->request_id);
        if ($o === null || ! in_array($actor->id, [$o->provider_actor_id, $r->customer_actor_id], true)) {
            throw new DomainException('not_found', 404);
        }

        return $o;
    }

    /** @return array<string, string> */
    private function label(LabourRequest $r): array
    {
        return ['request_id' => $r->id, 'number' => $r->number, 'title' => mb_substr($r->title, 0, 80)];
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
