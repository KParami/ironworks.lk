<?php

namespace App\Domain\Employment\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobApplicationEvent;
use App\Domain\Employment\Models\JobMessage;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Models\WorkerProfile;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Verification\Services\VerificationService;

/** Employment shapes for the API and website (IW-094). No NIC, phone or exact workplace is ever included. */
class EmploymentPresenter
{
    /** @param list<string> $codes @return list<array{code: string, title: string}> */
    private function skills(array $codes): array
    {
        static $cache = [];
        $l = app()->getLocale();

        return array_map(fn ($c) => ['code' => $c, 'title' => $cache[$c.$l] ??= (string) Category::query()->where('code', $c)->first()?->label($l)], $codes);
    }

    /** @return array<string, mixed> */
    public function vacancy(JobVacancy $v, bool $owner = false): array
    {
        $l = app()->getLocale();
        $out = [
            'id' => $v->id, 'number' => $v->number, 'title' => $v->title, 'duties' => $v->duties, 'source_locale' => $v->source_locale, 'skills' => $this->skills($v->skills ?? []),
            'district' => ['code' => $v->district, 'name' => SriLankaGeo::DISTRICTS[$v->district][$l] ?? $v->district], 'town' => $v->town,
            'work_type' => $v->work_type, 'shift' => $v->shift, 'employment_type' => $v->employment_type,
            'pay' => ['min' => $v->pay_min, 'max' => $v->pay_max, 'basis' => $v->pay_basis], 'openings' => $v->openings,
            'requirements' => $v->requirements, 'safety' => $v->safety, 'benefits' => $v->benefits, 'no_application_fee' => true,
            'employer' => ['actor_id' => $v->employer_actor_id, 'name' => RentalPresenter::providerName($v->employer_actor_id),
                'verification' => VerificationService::publicScope($v->employer_actor_id, Role::Employer->value)],
            'published_at' => $v->published_at?->utc()->toIso8601ZuluString(), 'expires_at' => $v->expires_at?->utc()->toIso8601ZuluString(),
        ];
        if ($owner) {
            $out += ['status' => $v->status, 'staff_note' => $v->staff_note, 'applications' => $v->application_counts ?? null];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function profile(?WorkerProfile $p): ?array
    {
        return $p === null ? null : ['headline' => $p->headline, 'skills' => $this->skills($p->skills ?? []), 'experience_years' => $p->experience_years,
            'qualifications' => $p->qualifications, 'languages' => $p->languages, 'available_from' => $p->available_from?->toDateString(),
            'districts' => $p->districts, 'job_types' => $p->job_types, 'about' => $p->about, 'alerts' => $p->alerts];
    }

    /** @return array<string, mixed> */
    public function application(JobApplication $a, string $side): array
    {
        $shared = $a->shared;
        if (isset($shared['skills']) && is_array($shared['skills'])) {
            $shared['skills'] = $this->skills($shared['skills']);
        }

        return [
            'id' => $a->id, 'number' => $a->number, 'side' => $side, 'status' => $a->status, 'note' => $a->note, 'shared' => $shared,
            'applicant' => $side === 'employer' ? RentalPresenter::providerName($a->worker_actor_id) : null,
            'vacancy' => ['id' => $a->vacancy->id, 'number' => $a->vacancy->number, 'title' => $a->vacancy->title, 'town' => $a->vacancy->town,
                'employer' => RentalPresenter::providerName($a->vacancy->employer_actor_id)],
            'timeline' => $a->relationLoaded('events') ? $a->events->map(fn (JobApplicationEvent $e) => ['status' => $e->status, 'side' => $e->side, 'note' => $e->note,
                'at' => $e->created_at->utc()->toIso8601ZuluString()])->values()->all() : [],
            'created_at' => $a->created_at->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function message(JobMessage $m, string $actorId): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $actorId, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => $m->read_at !== null];
    }
}
