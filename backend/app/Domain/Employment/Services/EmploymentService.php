<?php

namespace App\Domain\Employment\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobApplicationEvent;
use App\Domain\Employment\Models\JobMessage;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Models\WorkerProfile;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Employment vacancies, part 1 (IW-094; WORK5-01/02/04). An employment vacancy (employer seeks employee) is kept apart
 * from service requests (quotes) and labour supply. Verified EMPLOYERs publish vacancies with an approximate workplace
 * and must confirm that no fee is charged to applicants. WORKERs keep a profile (no NIC, no CV file yet) and apply
 * sharing only the fields they choose; the shared data is copied at apply time. Applications move
 * submitted → viewed → shortlisted → interview → offer → accepted, or rejected / withdrawn, with a timeline.
 * Contracts and payroll are out of scope. The module stays off until legal review (OD-14).
 */
class EmploymentService
{
    public const FINAL = ['accepted', 'rejected', 'withdrawn'];

    public const SHAREABLE = ['skills', 'experience_years', 'qualifications', 'languages', 'about', 'available_from'];

    /** Employer moves: action => [allowed from, new status, note required]. */
    private const EMPLOYER_MOVES = [
        'shortlist' => [['submitted', 'viewed'], 'shortlisted', false],
        'interview' => [['viewed', 'shortlisted'], 'interview', true],
        'offer' => [['shortlisted', 'interview'], 'offer', true],
        'reject' => [['submitted', 'viewed', 'shortlisted', 'interview', 'offer'], 'rejected', false],
    ];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ worker profile

    /** @param array<string, mixed> $data */
    public function saveProfile(User $user, Actor $actor, array $data): WorkerProfile
    {
        $this->role($user, $actor, Role::Worker, OrgAbility::EditProfile, false);
        foreach ($data['districts'] ?? [] as $d) {
            if (! isset(SriLankaGeo::DISTRICTS[$d])) {
                throw new DomainException('employment.invalid_district', 422);
            }
        }
        $p = WorkerProfile::query()->where('actor_id', $actor->id)->first() ?? new WorkerProfile;
        $p->forceFill([
            'actor_id' => $actor->id,
            'headline' => trim($data['headline']), 'skills' => $this->skills($data['skills'] ?? [], true), 'experience_years' => $data['experience_years'] ?? null,
            'qualifications' => $this->nullable($data['qualifications'] ?? null), 'languages' => array_values(array_unique($data['languages'] ?? [])),
            'available_from' => $data['available_from'] ?? null, 'districts' => array_values(array_unique($data['districts'] ?? [])),
            'job_types' => array_values(array_unique($data['job_types'] ?? [])), 'about' => $this->nullable($data['about'] ?? null),
            'alerts' => (bool) ($data['alerts'] ?? true),
        ])->save();
        $this->audit->record('employment.profile_saved', $user, $p, []);

        return $p;
    }

    public function profile(User $user, Actor $actor): ?WorkerProfile
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return WorkerProfile::query()->where('actor_id', $actor->id)->first();
    }

    // ------------------------------------------------------------------ employer: vacancies

    /** @param array<string, mixed> $data */
    public function saveVacancy(User $user, Actor $actor, ?string $id, array $data): JobVacancy
    {
        $this->role($user, $actor, Role::Employer, OrgAbility::EditProfile, false);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district'] ?? ''])) {
            throw new DomainException('employment.invalid_district', 422);
        }
        $negotiable = $data['pay_basis'] === 'negotiable';
        if (! $negotiable && $this->nullable($data['pay_min'] ?? null) === null) {
            throw new DomainException('employment.pay_required', 422);
        }
        if ($this->nullable($data['pay_max'] ?? null) !== null && $this->nullable($data['pay_min'] ?? null) !== null && (float) $data['pay_max'] < (float) $data['pay_min']) {
            throw new DomainException('employment.pay_range', 422);
        }
        $fields = [
            'title' => trim($data['title']), 'duties' => trim($data['duties']), 'source_locale' => $data['source_locale'] ?? 'en',
            'skills' => $this->skills($data['skills'] ?? [], true), 'district' => $data['district'], 'town' => trim($data['town']),
            'work_type' => $data['work_type'], 'shift' => $data['shift'], 'employment_type' => $data['employment_type'],
            'pay_min' => $this->nullable($data['pay_min'] ?? null), 'pay_max' => $this->nullable($data['pay_max'] ?? null), 'pay_basis' => $data['pay_basis'],
            'openings' => (int) ($data['openings'] ?? 1), 'requirements' => $this->nullable($data['requirements'] ?? null),
            'safety' => $this->nullable($data['safety'] ?? null), 'benefits' => $this->nullable($data['benefits'] ?? null),
        ];

        return DB::transaction(function () use ($user, $actor, $id, $fields) {
            if ($id === null) {
                $v = new JobVacancy;
                $v->forceFill($fields + ['employer_actor_id' => $actor->id, 'status' => 'draft', 'number' => 'JOB-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6))])->save();
                $this->audit->record('employment.vacancy_created', $user, $v, ['number' => $v->number]);

                return $v;
            }
            $v = JobVacancy::query()->where('employer_actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if (in_array($v->status, ['closed', 'expired'], true) || $v->staff_note !== null) {
                throw new DomainException('employment.not_editable', 409);
            }
            $v->forceFill($fields)->save();
            $this->audit->record('employment.vacancy_updated', $user, $v, ['number' => $v->number]);

            return $v;
        });
    }

    /** publish (verified, no-fee confirmation) | pause | resume | close. */
    public function vacancyAction(User $user, Actor $actor, string $id, string $action, bool $noFee = false): JobVacancy
    {
        $this->role($user, $actor, Role::Employer, OrgAbility::EditProfile, in_array($action, ['publish', 'resume'], true));

        $v = DB::transaction(function () use ($user, $actor, $id, $action, $noFee) {
            $v = JobVacancy::query()->where('employer_actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            $staffPaused = $v->staff_note !== null;
            switch ($action) {
                case 'publish':
                    if (! in_array($v->status, ['draft', 'expired'], true)) {
                        throw new DomainException('employment.wrong_status', 409);
                    }
                    if (! $noFee) {
                        throw new DomainException('employment.no_fee_required', 422);
                    }
                    $v->forceFill(['status' => 'published', 'published_at' => now(), 'no_fee_confirmed_at' => now(),
                        'expires_at' => now()->addDays((int) $this->setting('employment.vacancy_days'))]);
                    break;
                case 'pause':
                    $v->status === 'published' ? $v->forceFill(['status' => 'paused']) : throw new DomainException('employment.wrong_status', 409);
                    break;
                case 'resume':
                    ($v->status === 'paused' && ! $staffPaused && $v->expires_at?->isFuture()) ? $v->forceFill(['status' => 'published'])
                        : throw new DomainException('employment.wrong_status', 409);
                    break;
                case 'close':
                    in_array($v->status, ['draft', 'published', 'paused'], true) ? $v->forceFill(['status' => 'closed']) : throw new DomainException('employment.wrong_status', 409);
                    break;
                default:
                    throw new DomainException('not_found', 404);
            }
            $v->save();
            $this->audit->record('employment.vacancy_'.$action, $user, $v, ['number' => $v->number]);

            return $v;
        });
        if ($action === 'publish') {
            $this->notifyMatches($v);
        }

        return $v;
    }

    /** @return Collection<int, JobVacancy> */
    public function myVacancies(User $user, Actor $actor): Collection
    {
        $this->role($user, $actor, Role::Employer, OrgAbility::ViewActivity, false);

        return JobVacancy::query()->where('employer_actor_id', $actor->id)->latest()->get()
            ->each(fn (JobVacancy $v) => $v->setAttribute('application_counts', JobApplication::query()->where('vacancy_id', $v->id)
                ->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status')->all()));
    }

    public function ownVacancy(User $user, Actor $actor, string $id): JobVacancy
    {
        $this->role($user, $actor, Role::Employer, OrgAbility::ViewActivity, false);

        return JobVacancy::query()->where('employer_actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    /** @return Collection<int, JobApplication> */
    public function applicationsFor(User $user, Actor $actor, string $vacancyId): Collection
    {
        $v = $this->ownVacancy($user, $actor, $vacancyId);

        return JobApplication::query()->where('vacancy_id', $v->id)->orderBy('created_at')->get();
    }

    // ------------------------------------------------------------------ public board

    /** @param array<string, mixed> $f @return LengthAwarePaginator<int, JobVacancy> */
    public function search(array $f, int $perPage = 20): LengthAwarePaginator
    {
        $q = $this->visible();
        foreach (['district', 'employment_type', 'shift', 'work_type'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if (! empty($f['skill'])) {
            $q->whereRaw('skills @> ?::jsonb', [json_encode([$f['skill']])]);
        }
        if (! empty($f['q'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['q']).'%';
            $q->where(fn (Builder $w) => $w->where('title', 'ilike', $term)->orWhere('duties', 'ilike', $term)->orWhere('town', 'ilike', $term));
        }

        return $q->orderByDesc('published_at')->paginate($perPage);
    }

    public function publicVacancy(string $id): JobVacancy
    {
        return $this->visible()->find($id) ?? throw new DomainException('not_found', 404);
    }

    // ------------------------------------------------------------------ applications

    /** @param list<string> $share */
    public function apply(User $user, Actor $actor, string $vacancyId, array $share, ?string $note): JobApplication
    {
        $this->role($user, $actor, Role::Worker, OrgAbility::PostRequests, false);
        $v = $this->publicVacancy($vacancyId);
        if ($v->employer_actor_id === $actor->id) {
            throw new DomainException('employment.own_vacancy', 409);
        }
        SafetyService::guard($actor->id, $v->employer_actor_id);
        $p = WorkerProfile::query()->where('actor_id', $actor->id)->first() ?? throw new DomainException('employment.profile_required', 409);
        $open = JobApplication::query()->where('worker_actor_id', $actor->id)->whereNotIn('status', self::FINAL)->count();
        if ($open >= (int) $this->setting('employment.max_open_applications')) {
            throw new DomainException('employment.too_many_open', 409);
        }
        $shared = ['headline' => $p->headline];
        foreach (array_intersect(self::SHAREABLE, $share) as $field) {
            $value = $p->{$field};
            $shared[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }
        try {
            $a = DB::transaction(function () use ($actor, $v, $shared, $note) {
                $a = new JobApplication;
                $a->forceFill(['number' => 'APP-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'vacancy_id' => $v->id,
                    'worker_actor_id' => $actor->id, 'status' => 'submitted', 'shared' => $shared, 'note' => $this->nullable($note)])->save();
                $this->event($a, 'submitted', 'worker', null);

                return $a;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw new DomainException('employment.already_applied', 409);
            }
            throw $e;
        }
        $this->audit->record('employment.applied', $user, $a, ['vacancy' => $v->number, 'shared' => array_keys($shared)]);
        $this->notifications->notify($v->employer_actor_id, 'job_application', $this->label($v, $a));

        return $a;
    }

    /** @return array{0: JobApplication, 1: string} application and the caller's side */
    public function application(User $user, Actor $actor, string $id): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $a = JobApplication::query()->with(['vacancy', 'events'])->find($id) ?? throw new DomainException('not_found', 404);
        if ($a->worker_actor_id === $actor->id) {
            return [$a, 'worker'];
        }
        if ($a->vacancy->employer_actor_id === $actor->id) {
            if ($a->status === 'submitted') {
                $a->forceFill(['status' => 'viewed'])->save();
                $this->event($a, 'viewed', 'employer', null);
                $a->load('events');
            }

            return [$a, 'employer'];
        }
        throw new DomainException('not_found', 404);
    }

    /** @return Collection<int, JobApplication> */
    public function myApplications(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return JobApplication::query()->with('vacancy')->where('worker_actor_id', $actor->id)->latest()->get();
    }

    /** Employer: shortlist | interview | offer | reject. Worker: withdraw | accept | decline. */
    public function move(User $user, Actor $actor, string $id, string $action, ?string $note): JobApplication
    {
        [, $side] = $this->application($user, $actor, $id);
        $this->access->authorize($user, $actor, $side === 'employer' ? OrgAbility::ConfirmAwards : OrgAbility::PostRequests, true);
        $note = $this->nullable($note);

        return DB::transaction(function () use ($user, $id, $side, $action, $note) {
            $a = JobApplication::query()->with('vacancy')->lockForUpdate()->find($id);
            if ($side === 'employer') {
                $move = self::EMPLOYER_MOVES[$action] ?? throw new DomainException('auth.forbidden', 403);
                [$from, $to, $needsNote] = $move;
                if ($needsNote && $note === null) {
                    throw new DomainException('employment.note_required', 422);
                }
            } else {
                [$from, $to] = match ($action) {
                    'withdraw' => [['submitted', 'viewed', 'shortlisted', 'interview', 'offer'], 'withdrawn'],
                    'accept' => [['offer'], 'accepted'],
                    'decline' => [['offer'], 'withdrawn'],
                    default => throw new DomainException('auth.forbidden', 403),
                };
            }
            if (! in_array($a->status, $from, true)) {
                throw new DomainException('employment.wrong_status', 409);
            }
            $a->forceFill(['status' => $to])->save();
            $this->event($a, $to, $side, $note);
            if ($note !== null) {
                $this->storeMessage($a, $side === 'employer' ? $a->vacancy->employer_actor_id : $a->worker_actor_id, $note);
            }
            $this->audit->record('employment.application_'.$action, $user, $a, ['number' => $a->number]);
            $this->notifications->notify($side === 'employer' ? $a->worker_actor_id : $a->vacancy->employer_actor_id, 'job_update', $this->label($a->vacancy, $a));

            return $a;
        });
    }

    /** @return Collection<int, JobMessage> */
    public function messages(User $user, Actor $actor, string $id): Collection
    {
        [$a] = $this->application($user, $actor, $id);
        JobMessage::query()->where('application_id', $a->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

        return JobMessage::query()->where('application_id', $a->id)->orderBy('created_at')->get();
    }

    public function send(User $user, Actor $actor, string $id, string $body): JobMessage
    {
        [$a, $side] = $this->application($user, $actor, $id);
        $this->access->authorize($user, $actor, $side === 'employer' ? OrgAbility::ConfirmAwards : OrgAbility::PostRequests, true);
        if (in_array($a->status, ['rejected', 'withdrawn'], true)) {
            throw new DomainException('employment.wrong_status', 409);
        }
        SafetyService::guard($actor->id, $side === 'employer' ? $a->worker_actor_id : $a->vacancy->employer_actor_id);
        $m = $this->storeMessage($a, $actor->id, $body);
        $this->notifications->notify($side === 'employer' ? $a->worker_actor_id : $a->vacancy->employer_actor_id, 'job_message',
            $this->label($a->vacancy, $a) + ['key' => 'jm-'.$a->id], 'jm-'.$a->id);

        return $m;
    }

    // ------------------------------------------------------------------ staff and jobs

    /** Staff pause (note) or release a vacancy (WORK5-04). */
    public function moderate(StaffUser $staff, string $id, ?string $note): JobVacancy
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $v = JobVacancy::query()->find($id) ?? throw new DomainException('not_found', 404);
        $note = $this->nullable($note);
        if ($note !== null && in_array($v->status, ['published', 'paused'], true)) {
            $v->forceFill(['status' => 'paused', 'staff_note' => $note])->save();
        } elseif ($note === null && $v->staff_note !== null) {
            $v->forceFill(['status' => $v->expires_at?->isFuture() ? 'published' : 'expired', 'staff_note' => null])->save();
        } else {
            throw new DomainException('employment.wrong_status', 409);
        }
        $this->audit->record($note === null ? 'employment.vacancy_released' : 'employment.vacancy_paused_by_staff', $staff, $v, ['number' => $v->number]);
        $this->notifications->notify($v->employer_actor_id, 'job_update', $this->label($v, null));

        return $v;
    }

    public function expire(): int
    {
        return JobVacancy::query()->where('status', 'published')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ internals

    /** @return Builder<JobVacancy> */
    private function visible(): Builder
    {
        return JobVacancy::query()->where('status', 'published')->where('expires_at', '>', now())
            ->whereIn('employer_actor_id', ActorRole::query()->where('role', Role::Employer->value)->where('status', ActorRole::STATUS_ACTIVE)->select('actor_id'));
    }

    /** Workers who opted in, prefer this district (or any) and share a skill (when the vacancy lists skills). Safe summary only. */
    private function notifyMatches(JobVacancy $v): void
    {
        $q = WorkerProfile::query()->where('alerts', true)->where('actor_id', '!=', $v->employer_actor_id)
            ->where(fn (Builder $w) => $w->whereRaw("districts = '[]'::jsonb")->orWhereRaw('districts @> ?::jsonb', [json_encode([$v->district])]))
            ->whereIn('actor_id', ActorRole::query()->where('role', Role::Worker->value)->where('status', ActorRole::STATUS_ACTIVE)->select('actor_id'));
        if ($v->skills !== []) {
            $q->where(fn (Builder $w) => collect($v->skills)->each(fn ($s) => $w->orWhereRaw('skills @> ?::jsonb', [json_encode([$s])])));
        }
        $this->notifications->notifyMany($q->limit(500)->pluck('actor_id')->all(), 'job_match', $this->label($v, null));
    }

    private function role(User $user, Actor $actor, Role $role, OrgAbility $ability, bool $needsVerified): void
    {
        $this->access->authorize($user, $actor, $ability, $ability !== OrgAbility::ViewActivity);
        $r = $actor->roles()->where('role', $role->value)->first();
        if ($r === null || ! in_array($r->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true)) {
            throw new DomainException($role === Role::Worker ? 'employment.not_worker' : 'employment.not_employer', 403);
        }
        if (($needsVerified || $role === Role::Worker) && $r->status !== ActorRole::STATUS_ACTIVE) {
            throw new DomainException('employment.not_verified', 403);
        }
    }

    /** @param list<string> $codes @return list<string> */
    private function skills(array $codes, bool $allowEmpty): array
    {
        $codes = array_values(array_unique(array_map('strval', $codes)));
        if ((! $allowEmpty && $codes === []) || count($codes) > 15) {
            throw new DomainException('employment.invalid_skill', 422);
        }
        if ($codes !== [] && Category::query()->whereIn('code', $codes)->where('level', 'leaf')->where('enabled', true)->where('module', 'labour')->count() !== count($codes)) {
            throw new DomainException('employment.invalid_skill', 422);
        }

        return $codes;
    }

    private function event(JobApplication $a, string $status, string $side, ?string $note): void
    {
        $e = new JobApplicationEvent;
        $e->forceFill(['application_id' => $a->id, 'status' => $status, 'side' => $side, 'note' => $note === null ? null : mb_substr($note, 0, 1000)])->save();
    }

    private function storeMessage(JobApplication $a, string $senderId, string $body): JobMessage
    {
        $m = new JobMessage;
        $m->forceFill(['application_id' => $a->id, 'sender_actor_id' => $senderId, 'body' => trim($body)])->save();

        return $m;
    }

    /** @return array<string, string> */
    private function label(JobVacancy $v, ?JobApplication $a): array
    {
        return ['vacancy_id' => $v->id, 'number' => $a?->number ?? $v->number, 'title' => mb_substr($v->title, 0, 80)] + ($a === null ? [] : ['application_id' => $a->id]);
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
