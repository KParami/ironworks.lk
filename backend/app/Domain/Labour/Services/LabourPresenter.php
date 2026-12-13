<?php

namespace App\Domain\Labour\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourChange;
use App\Domain\Labour\Models\LabourIncident;
use App\Domain\Labour\Models\LabourMessage;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourOfferWorker;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Models\LabourWorker;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Verification\Services\VerificationService;

/**
 * Labour JSON/view shapes shared by the API and the website (IW-092). Never includes the customer's identity for providers,
 * nor any worker contact data (none is stored). Owner-only worker fields only when $owner is true.
 */
class LabourPresenter
{
    public function skillTitle(string $code): string
    {
        static $cache = [];

        return $cache[$code.app()->getLocale()] ??= (string) Category::query()->where('code', $code)->first()?->label(app()->getLocale());
    }

    /** @return array<string, mixed> */
    public function worker(LabourWorker $w, bool $owner): array
    {
        $out = ['id' => $w->id, 'name' => $w->name, 'skills' => collect($w->skills)->map(fn ($s) => ['code' => $s, 'title' => $this->skillTitle($s)])->all(),
            'experience_years' => $w->experience_years];
        if ($owner) {
            $out += ['district' => $w->district, 'day_rate' => $w->day_rate, 'overtime_rate' => $w->overtime_rate, 'notes' => $w->notes, 'active' => $w->active];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function request(LabourRequest $r, bool $customer): array
    {
        $l = app()->getLocale();

        return [
            'id' => $r->id, 'number' => $r->number, 'mine' => $customer, 'title' => $r->title, 'description' => $r->description, 'source_locale' => $r->source_locale,
            'positions' => collect($r->positions)->map(fn ($p) => ['skill' => $p['skill'], 'title' => $this->skillTitle($p['skill']), 'quantity' => $p['quantity']])->all(),
            'district' => ['code' => $r->district, 'name' => SriLankaGeo::DISTRICTS[$r->district][$l] ?? $r->district], 'area' => $r->area,
            'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString(), 'hours' => $r->hours,
            'facilities' => $r->facilities, 'safety' => $r->safety, 'budget_day_rate' => $r->budget_day_rate, 'status' => $r->status,
            'expires_at' => $r->expires_at->utc()->toIso8601ZuluString(), 'created_at' => $r->created_at->utc()->toIso8601ZuluString(),
        ] + ($customer ? ['hidden_reason' => $r->hidden_reason, 'offer_count' => (int) ($r->offers_count ?? 0)] : []);
    }

    /** @return array<string, mixed> */
    public function offer(LabourOffer $o): array
    {
        return [
            'id' => $o->id, 'request_id' => $o->request_id, 'status' => $o->status, 'day_total' => $o->day_total, 'total' => $o->total, 'terms' => $o->terms,
            'valid_until' => $o->valid_until->toDateString(),
            'provider' => ['actor_id' => $o->provider_actor_id, 'name' => RentalPresenter::providerName($o->provider_actor_id),
                'verification' => VerificationService::publicScope($o->provider_actor_id, Role::LabourProvider->value)],
            'workers' => $o->workers->map(fn (LabourOfferWorker $ow) => ['worker_id' => $ow->worker_id, 'name' => $ow->worker->name, 'skill' => $ow->skill,
                'skill_title' => $this->skillTitle($ow->skill), 'experience_years' => $ow->worker->experience_years, 'day_rate' => $ow->day_rate])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function attendance(LabourAttendance $a): array
    {
        return ['id' => $a->id, 'work_date' => $a->work_date->toDateString(), 'status' => $a->status, 'check_in' => $a->check_in, 'check_out' => $a->check_out,
            'overtime_hours' => (string) $a->overtime_hours, 'overtime_approved' => $a->overtime_approved, 'note' => $a->note, 'review' => $a->review,
            'customer_note' => $a->customer_note, 'revision' => $a->revision, 'history' => $a->history ?? [], 'site_code_verified' => $a->site_code_verified];
    }

    /** @return array<string, mixed> */
    public function assignment(LabourAssignment $a): array
    {
        return ['id' => $a->id, 'worker' => $a->worker->name, 'skill' => $a->skill, 'skill_title' => $this->skillTitle($a->skill),
            'start_date' => $a->start_date->toDateString(), 'end_date' => $a->end_date->toDateString(), 'day_rate' => $a->day_rate, 'overtime_rate' => $a->overtime_rate,
            'released' => $a->released_at !== null, 'release_reason' => $a->release_reason,
            'attendance' => $a->attendance->map(fn (LabourAttendance $x) => $this->attendance($x))->values()->all()];
    }

    /** @return array<string, mixed> */
    public function change(LabourChange $c): array
    {
        return ['id' => $c->id, 'assignment_id' => $c->assignment_id, 'kind' => $c->kind, 'proposed_by' => $c->proposed_by, 'status' => $c->status,
            'new_worker' => $c->new_worker_id === null ? null : LabourWorker::query()->find($c->new_worker_id)?->name,
            'from_date' => $c->from_date?->toDateString(), 'new_end_date' => $c->new_end_date?->toDateString(), 'reason' => $c->reason,
            'decision_note' => $c->decision_note, 'created_at' => $c->created_at->utc()->toIso8601ZuluString(), 'decided_at' => $c->decided_at?->utc()->toIso8601ZuluString()];
    }

    /** @return array<string, mixed> */
    public function incident(LabourIncident $i): array
    {
        return ['id' => $i->id, 'side' => $i->side, 'kind' => $i->kind, 'occurred_on' => $i->occurred_on->toDateString(), 'description' => $i->description,
            'action_taken' => $i->action_taken, 'created_at' => $i->created_at->utc()->toIso8601ZuluString()];
    }

    /** @return array<string, mixed> */
    public function message(LabourMessage $m, string $actorId): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $actorId, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => $m->read_at !== null];
    }
}
