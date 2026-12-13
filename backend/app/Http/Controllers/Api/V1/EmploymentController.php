<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobMessage;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Services\EmploymentPresenter;
use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Employment vacancies (IW-094). The vacancy board is public; everything else acts for X-Actor-Id. */
class EmploymentController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    public function __construct(private readonly EmploymentService $jobs, private readonly EmploymentPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    public function search(Request $request): JsonResponse
    {
        $f = $request->validate(['district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))], 'skill' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'temporary'])], 'shift' => ['nullable', Rule::in(['day', 'night', 'rotating', 'flexible'])],
            'work_type' => ['nullable', Rule::in(['on_site', 'field', 'mixed'])], 'q' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $p = $this->jobs->search($f);

        return response()->json(['data' => collect($p->items())->map(fn (JobVacancy $v) => $this->present->vacancy($v))->values(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function show(string $vacancyId): JsonResponse
    {
        return response()->json($this->present->vacancy($this->jobs->publicVacancy($vacancyId)));
    }

    // worker
    public function profile(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['profile' => $this->present->profile($this->jobs->profile($ctx->user, $ctx->actor))]);
    }

    public function saveProfile(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            'headline' => ['required', 'string', 'min:3', 'max:120', self::TEXT], 'skills' => ['nullable', 'array', 'max:15'], 'skills.*' => ['string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'], 'qualifications' => ['nullable', 'string', 'max:1000', self::TEXT],
            'languages' => ['nullable', 'array', 'max:3'], 'languages.*' => [Rule::in(['en', 'si', 'ta'])], 'available_from' => ['nullable', 'date_format:Y-m-d'],
            'districts' => ['nullable', 'array', 'max:25'], 'districts.*' => ['string', 'regex:/^LK-[0-9]{2}$/'],
            'job_types' => ['nullable', 'array', 'max:4'], 'job_types.*' => [Rule::in(['full_time', 'part_time', 'contract', 'temporary'])],
            'about' => ['nullable', 'string', 'max:1000', self::TEXT], 'alerts' => ['nullable', 'boolean'],
        ]);

        return response()->json(['profile' => $this->present->profile($this->jobs->saveProfile($ctx->user, $ctx->actor, $d))]);
    }

    public function apply(Request $request, string $vacancyId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['share' => ['nullable', 'array'], 'share.*' => [Rule::in(EmploymentService::SHAREABLE)], 'note' => ['nullable', 'string', 'max:2000', self::TEXT]]);
        $a = $this->jobs->apply($ctx->user, $ctx->actor, $vacancyId, $d['share'] ?? [], $d['note'] ?? null);

        return response()->json($this->present->application($a->load(['vacancy', 'events']), 'worker'), 201);
    }

    public function myApplications(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->jobs->myApplications($ctx->user, $ctx->actor)->map(fn (JobApplication $a) => $this->present->application($a, 'worker'))->values()]);
    }

    // employer
    /** @return array<string, mixed> */
    private function vacancyRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT], 'duties' => ['required', 'string', 'min:20', 'max:5000', self::TEXT],
            'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])], 'skills' => ['nullable', 'array', 'max:15'], 'skills.*' => ['string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'town' => ['required', 'string', 'min:2', 'max:60', self::TEXT],
            'work_type' => ['required', Rule::in(['on_site', 'field', 'mixed'])], 'shift' => ['required', Rule::in(['day', 'night', 'rotating', 'flexible'])],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'temporary'])],
            'pay_basis' => ['required', Rule::in(['hour', 'day', 'month', 'negotiable'])], 'pay_min' => self::MONEY, 'pay_max' => self::MONEY,
            'openings' => ['nullable', 'integer', 'min:1', 'max:500'], 'requirements' => ['nullable', 'string', 'max:2000', self::TEXT],
            'safety' => ['nullable', 'string', 'max:1000', self::TEXT], 'benefits' => ['nullable', 'string', 'max:1000', self::TEXT],
        ];
    }

    public function myVacancies(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->jobs->myVacancies($ctx->user, $ctx->actor)->map(fn (JobVacancy $v) => $this->present->vacancy($v, true))->values()]);
    }

    public function saveVacancy(Request $request, ?string $vacancyId = null): JsonResponse
    {
        $ctx = $this->ctx($request);
        $v = $this->jobs->saveVacancy($ctx->user, $ctx->actor, $vacancyId, $request->validate($this->vacancyRules()));

        return response()->json($this->present->vacancy($v, true), $vacancyId === null ? 201 : 200);
    }

    public function vacancyAction(Request $request, string $vacancyId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['no_application_fee' => ['nullable', 'boolean']]);

        return response()->json($this->present->vacancy($this->jobs->vacancyAction($ctx->user, $ctx->actor, $vacancyId, $action, (bool) ($d['no_application_fee'] ?? false)), true));
    }

    public function applicationsFor(Request $request, string $vacancyId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->jobs->applicationsFor($ctx->user, $ctx->actor, $vacancyId)->map(fn (JobApplication $a) => $this->present->application($a, 'employer'))->values()]);
    }

    // both sides
    public function application(Request $request, string $applicationId): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$a, $side] = $this->jobs->application($ctx->user, $ctx->actor, $applicationId);

        return response()->json($this->present->application($a, $side));
    }

    public function move(Request $request, string $applicationId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:1000', self::TEXT]]);
        $this->jobs->move($ctx->user, $ctx->actor, $applicationId, $action, $d['note'] ?? null);
        [$a, $side] = $this->jobs->application($ctx->user, $ctx->actor, $applicationId);

        return response()->json($this->present->application($a, $side));
    }

    public function messages(Request $request, string $applicationId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->jobs->messages($ctx->user, $ctx->actor, $applicationId)->map(fn (JobMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $applicationId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return response()->json($this->present->message($this->jobs->send($ctx->user, $ctx->actor, $applicationId, $d['body']), $ctx->actor->id), 201);
    }
}
