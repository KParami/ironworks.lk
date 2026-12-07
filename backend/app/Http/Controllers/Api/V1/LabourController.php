<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourMessage;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Models\LabourWorker;
use App\Domain\Labour\Services\LabourPresenter;
use App\Domain\Labour\Services\LabourService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Labour supply (IW-092). Requests are seen only by the customer and by labour providers (never public); the customer's
 * identity and contact are not shown to providers. Everything acts for the profile in X-Actor-Id.
 */
class LabourController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'];

    public function __construct(private readonly LabourService $labour, private readonly LabourPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    // ------------------------------------------------------------ provider

    /** @return array<string, mixed> */
    private function workerRules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:80', self::TEXT], 'skills' => ['required', 'array', 'min:1', 'max:10'], 'skills.*' => ['string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'], 'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'day_rate' => self::MONEY, 'overtime_rate' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'], 'notes' => ['nullable', 'string', 'max:500', self::TEXT],
            'active' => ['nullable', 'boolean']];
    }

    public function workers(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->labour->workers($ctx->user, $ctx->actor)->map(fn (LabourWorker $w) => $this->present->worker($w, true))->values()]);
    }

    public function saveWorker(Request $request, ?string $workerId = null): JsonResponse
    {
        $ctx = $this->ctx($request);
        $w = $this->labour->saveWorker($ctx->user, $ctx->actor, $workerId, $request->validate($this->workerRules()));

        return response()->json($this->present->worker($w, true), $workerId === null ? 201 : 200);
    }

    public function feed(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))]]);

        return response()->json(['data' => $this->labour->feed($ctx->user, $ctx->actor, $d['district'] ?? null)->map(fn (LabourRequest $r) => $this->present->request($r, false))->values()]);
    }

    public function asProvider(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->labour->requestForProvider($ctx->user, $ctx->actor, $requestId);

        return response()->json($this->present->request($r, false) + ['my_offer' => $this->labour->offersFor($ctx->user, $ctx->actor, $r)->map(fn ($o) => $this->present->offer($o))->first()]);
    }

    public function submitOffer(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['workers' => ['required', 'array', 'min:1', 'max:50'], 'workers.*.worker_id' => ['required', 'uuid'],
            'workers.*.skill' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'workers.*.day_rate' => self::MONEY,
            'terms' => ['nullable', 'string', 'max:1000', self::TEXT], 'valid_until' => ['required', 'date_format:Y-m-d']]);

        return response()->json($this->present->offer($this->labour->submitOffer($ctx->user, $ctx->actor, $requestId, $d)));
    }

    public function withdraw(Request $request, string $offerId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->offer($this->labour->withdrawOffer($ctx->user, $ctx->actor, $offerId)->load('workers.worker')));
    }

    public function myOffers(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->labour->myOffers($ctx->user, $ctx->actor)->map(fn (LabourOffer $o) => $this->present->offer($o) + ['request' => ['title' => $o->request->title,
            'number' => $o->request->number, 'status' => $o->request->status, 'start_date' => $o->request->start_date->toDateString()]])->values()]);
    }

    public function recordAttendance(Request $request, string $assignmentId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['work_date' => ['required', 'date_format:Y-m-d'], 'status' => ['required', Rule::in(array_keys(LabourService::DAY_SHARE))],
            'check_in' => ['nullable', 'date_format:H:i'], 'check_out' => ['nullable', 'date_format:H:i'],
            'overtime_hours' => ['nullable', 'string', 'regex:/^(\d|1[0-2])(\.(0|25|5|50|75))?$/'], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return response()->json($this->present->attendance($this->labour->recordAttendance($ctx->user, $ctx->actor, $assignmentId, $d)));
    }

    // ------------------------------------------------------------ customer

    public function store(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT], 'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT],
            'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'positions' => ['required', 'array', 'min:1', 'max:10'], 'positions.*.skill' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'positions.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'area' => ['nullable', 'string', 'max:60', self::TEXT],
            'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'], 'hours' => ['required', 'string', 'max:40', self::TEXT],
            'facilities' => ['nullable', 'string', 'max:500', self::TEXT], 'safety' => ['nullable', 'string', 'max:500', self::TEXT],
            'budget_day_rate' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
        ]);

        return response()->json($this->present->request($this->labour->createRequest($ctx->user, $ctx->actor, $d), true), 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->labour->myRequests($ctx->user, $ctx->actor)->map(fn (LabourRequest $r) => $this->present->request($r, true))->values()]);
    }

    public function show(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->labour->ownRequest($ctx->user, $ctx->actor, $requestId);

        return response()->json($this->present->request($r, true) + ['offers' => $this->labour->offersFor($ctx->user, $ctx->actor, $r)->map(fn ($o) => $this->present->offer($o))->values()]);
    }

    public function cancel(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->request($this->labour->cancelRequest($ctx->user, $ctx->actor, $requestId), true));
    }

    public function accept(Request $request, string $offerId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->offer($this->labour->acceptOffer($ctx->user, $ctx->actor, $offerId)->load('workers.worker')));
    }

    public function review(Request $request, string $attendanceId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['approve_overtime' => ['nullable', 'boolean'], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return response()->json($this->present->attendance($this->labour->reviewAttendance($ctx->user, $ctx->actor, $attendanceId, $action === 'confirm',
            (bool) ($d['approve_overtime'] ?? false), $d['note'] ?? null)));
    }

    // ------------------------------------------------------------ both

    public function work(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$r, $accepted, $assignments] = $this->labour->work($ctx->user, $ctx->actor, $requestId);

        return response()->json([
            'request' => $this->present->request($r, $r->customer_actor_id === $ctx->actor->id),
            'offer' => $accepted === null ? null : $this->present->offer($accepted->load('workers.worker')),
            'assignments' => $assignments->map(fn (LabourAssignment $a) => $this->present->assignment($a))->values(),
            'timesheet' => $this->labour->timesheet($assignments),
        ]);
    }

    public function messages(Request $request, string $offerId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->labour->messages($ctx->user, $ctx->actor, $offerId)->map(fn (LabourMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $offerId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);
        $m = $this->labour->send($ctx->user, $ctx->actor, $offerId, $d['body']);

        return response()->json(['id' => $m->id, 'mine' => true, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => false], 201);
    }
}
