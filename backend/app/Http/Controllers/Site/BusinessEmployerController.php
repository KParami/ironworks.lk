<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Services\EmploymentPresenter;
use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Employer on the website (IW-051g, SUR-04): vacancies (draft, publish with the no-fee confirmation,
 * pause, resume, close) and applications (only what each applicant chose to share; shortlist, interview, offer, reject;
 * timeline; private messages). Behind the `portal` middleware; everything goes through EmploymentService as that
 * person for that profile. Workers never pay to apply (the confirmation is required to publish).
 */
class BusinessEmployerController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    public function __construct(private readonly EmploymentService $jobs, private readonly EmploymentPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        abort_unless($ctx->actor->roles->contains(fn ($r) => $r->role === Role::Employer
            && in_array($r->status, ['active', 'pending_verification'], true)), 404);

        return $ctx;
    }

    private function moduleOn(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('employment', 'provider'), 404);
    }

    public function vacancies(Request $request): View
    {
        $ctx = $this->ctx($request);
        try {
            $list = $this->jobs->myVacancies($ctx->user, $ctx->actor);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.em.vacancies', ['vacancies' => $list->map(fn (JobVacancy $v) => $this->present->vacancy($v, true))->all()]);
    }

    public function newVacancy(Request $request, CategoryService $categories): View
    {
        $this->ctx($request);
        $this->moduleOn();

        return view('site.business.em.vacancy', ['v' => null, 'applications' => [], 'families' => $categories->tree(App::getLocale(), 'labour'), 'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function vacancy(Request $request, CategoryService $categories, string $vacancyId): View
    {
        $ctx = $this->ctx($request);
        try {
            $v = $this->jobs->ownVacancy($ctx->user, $ctx->actor, $vacancyId);
            $apps = $this->jobs->applicationsFor($ctx->user, $ctx->actor, $vacancyId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.em.vacancy', ['v' => $this->present->vacancy($v, true), 'families' => $categories->tree(App::getLocale(), 'labour'),
            'districts' => SriLankaGeo::DISTRICTS,
            'applications' => $apps->map(fn (JobApplication $a) => $this->present->application($a->loadMissing('vacancy'), 'employer'))->all()]);
    }

    public function saveVacancy(Request $request, ?string $vacancyId = null): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $d = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT], 'duties' => ['required', 'string', 'min:20', 'max:5000', self::TEXT],
            'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])], 'skills' => ['nullable', 'array', 'max:15'], 'skills.*' => ['string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'town' => ['required', 'string', 'min:2', 'max:60', self::TEXT],
            'work_type' => ['required', Rule::in(['on_site', 'field', 'mixed'])], 'shift' => ['required', Rule::in(['day', 'night', 'rotating', 'flexible'])],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'temporary'])],
            'pay_basis' => ['required', Rule::in(['hour', 'day', 'month', 'negotiable'])], 'pay_min' => self::MONEY, 'pay_max' => self::MONEY,
            'openings' => ['nullable', 'integer', 'min:1', 'max:500'], 'requirements' => ['nullable', 'string', 'max:2000', self::TEXT],
            'safety' => ['nullable', 'string', 'max:1000', self::TEXT], 'benefits' => ['nullable', 'string', 'max:1000', self::TEXT],
        ]);
        $d = array_map(fn ($x) => $x === '' ? null : $x, $d);
        $d['skills'] = array_values(array_unique($d['skills'] ?? []));
        try {
            $v = $this->jobs->saveVacancy($ctx->user, $ctx->actor, $vacancyId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.biz.em.vacancy', $v->id)->with('status', __('site.bz_saved'));
    }

    public function vacancyAction(Request $request, string $vacancyId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $d = $request->validate(['no_application_fee' => ['nullable', 'boolean']]);

        return $this->attempt(fn () => $this->jobs->vacancyAction($ctx->user, $ctx->actor, $vacancyId, $action, (bool) ($d['no_application_fee'] ?? false)),
            __('site.emw_done_'.$action));
    }

    public function application(Request $request, string $applicationId): View
    {
        $ctx = $this->ctx($request);
        try {
            [$a, $side] = $this->jobs->application($ctx->user, $ctx->actor, $applicationId);
            abort_unless($side === 'employer', 404);
            $messages = $this->jobs->messages($ctx->user, $ctx->actor, $applicationId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.em.application', ['a' => $this->present->application($a, 'employer'),
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $ctx->actor->id))->all()]);
    }

    public function move(Request $request, string $applicationId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownApplication($ctx, $applicationId);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:1000', self::TEXT]]);

        return $this->attempt(fn () => $this->jobs->move($ctx->user, $ctx->actor, $applicationId, $action, ($d['note'] ?? '') === '' ? null : $d['note']),
            __('site.hw_done'));
    }

    public function message(Request $request, string $applicationId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        $this->ownApplication($ctx, $applicationId);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->jobs->send($ctx->user, $ctx->actor, $applicationId, $d['body']), null);
    }

    private function ownApplication(ActorContext $ctx, string $applicationId): void
    {
        abort_unless(JobApplication::query()->whereKey($applicationId)
            ->whereIn('vacancy_id', JobVacancy::query()->where('employer_actor_id', $ctx->actor->id)->select('id'))->exists(), 404);
    }

    private function attempt(callable $fn, ?string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return $ok === null ? back() : back()->with('status', $ok);
    }

    private function fail(DomainException $e): RedirectResponse
    {
        if ($e->status === 404) {
            abort(404);
        }

        return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
    }
}
