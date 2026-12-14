<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourChange;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Models\LabourWorker;
use App\Domain\Labour\Services\LabourChangeService;
use App\Domain\Labour\Services\LabourPresenter;
use App\Domain\Labour\Services\LabourService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Labour supply on the website (IW-051e, SUR-04): workers (with stated certificates, rates, shift, radius),
 * open labour requests and offers, and the work page — record each day (status, times, overtime, optional site code),
 * propose a replacement or an extension, answer the customer's changes, safety incidents, the timesheet and messages.
 * Behind the `portal` middleware; everything goes through LabourService / LabourChangeService as that person for that
 * profile. The website does not record check-in locations and has no offline queue (those stay in the app).
 */
class BusinessLabourController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    public function __construct(private readonly LabourService $labour, private readonly LabourPresenter $present, private readonly LabourChangeService $changes) {}

    private function ctx(Request $request): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        abort_unless($ctx->actor->roles->contains(fn ($r) => $r->role === Role::LabourProvider
            && in_array($r->status, ['active', 'pending_verification'], true)), 404);

        return $ctx;
    }

    private function moduleOn(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('labour', 'provider'), 404);
    }

    // ------------------------------------------------------------ workers

    public function workers(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.lb.workers', ['workers' => $this->labour->workers($ctx->user, $ctx->actor)
            ->map(fn (LabourWorker $w) => $this->present->worker($w, true))->all()]);
    }

    public function newWorker(Request $request, CategoryService $categories): View
    {
        $this->ctx($request);
        $this->moduleOn();

        return view('site.business.lb.worker', ['w' => null, 'families' => $categories->tree(App::getLocale(), 'labour'), 'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function worker(Request $request, CategoryService $categories, string $workerId): View
    {
        $ctx = $this->ctx($request);
        $w = LabourWorker::query()->whereKey($workerId)->where('actor_id', $ctx->actor->id)->first();
        abort_if($w === null, 404);

        return view('site.business.lb.worker', ['w' => $this->present->worker($w, true), 'families' => $categories->tree(App::getLocale(), 'labour'),
            'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function saveWorker(Request $request, ?string $workerId = null): RedirectResponse
    {
        $ctx = $this->ctx($request);
        if ($workerId === null) {
            $this->moduleOn();
        }
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80', self::TEXT], 'skills' => ['required', 'array', 'min:1', 'max:10'],
            'skills.*' => ['string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'day_rate' => self::MONEY, 'overtime_rate' => self::MONEY,
            'notes' => ['nullable', 'string', 'max:500', self::TEXT], 'active' => ['nullable', 'boolean'],
            'certificates' => ['nullable', 'array', 'max:10'], 'certificates.*.name' => ['nullable', 'string', 'max:80', self::TEXT],
            'certificates.*.issuer' => ['nullable', 'string', 'max:80', self::TEXT], 'certificates.*.expires_on' => ['nullable', 'date_format:Y-m-d'],
            'work_radius_km' => ['nullable', 'integer', 'min:1', 'max:300'], 'shift' => ['nullable', Rule::in(['day', 'night', 'any'])],
            'available_from' => ['nullable', 'date_format:Y-m-d']]);
        // Empty certificate rows are ignored; a row with only an issuer or date needs a name.
        $certs = [];
        foreach ($d['certificates'] ?? [] as $i => $c) {
            $c = array_map(fn ($v) => $v === '' ? null : $v, $c);
            if (($c['name'] ?? null) === null) {
                if (($c['issuer'] ?? null) !== null || ($c['expires_on'] ?? null) !== null) {
                    return back()->withInput()->withErrors(["certificates.$i.name" => __('site.lw_cert_needs_name')]);
                }

                continue;
            }
            $certs[] = array_filter(['name' => $c['name'], 'issuer' => $c['issuer'] ?? null, 'expires_on' => $c['expires_on'] ?? null], fn ($v) => $v !== null);
        }
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $d['certificates'] = $certs;
        $d['skills'] = array_values(array_unique($d['skills']));
        $d['active'] = (bool) ($d['active'] ?? true);
        try {
            $w = $this->labour->saveWorker($ctx->user, $ctx->actor, $workerId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.biz.lb.worker', $w->id)->with('status', __('site.bz_saved'));
    }

    // ------------------------------------------------------------ requests and offers

    public function feed(Request $request): View
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $error = null;
        $list = collect();
        try {
            $list = $this->labour->feed($ctx->user, $ctx->actor, null);
        } catch (DomainException $e) {
            $error = $e->errorCode;
        }
        $mine = LabourOffer::query()->where('provider_actor_id', $ctx->actor->id)->whereIn('request_id', $list->pluck('id'))->pluck('status', 'request_id');

        return view('site.business.lb.feed', ['error' => $error, 'mine' => $mine,
            'items' => $list->map(fn (LabourRequest $r) => $this->present->request($r, false))->all()]);
    }

    public function request(Request $request, string $requestId): View
    {
        $ctx = $this->ctx($request);
        try {
            $r = $this->labour->requestForProvider($ctx->user, $ctx->actor, $requestId);
            $offer = $this->labour->offersFor($ctx->user, $ctx->actor, $r)->first();
        } catch (DomainException $e) {
            abort($e->status === 404 ? 404 : 403);
        }
        $workers = LabourWorker::query()->where('actor_id', $ctx->actor->id)->where('active', true)->orderBy('name')->get();

        return view('site.business.lb.request', ['r' => $this->present->request($r, false), 'offer' => $offer === null ? null : $this->present->offer($offer),
            'workers' => $workers->map(fn (LabourWorker $w) => $this->present->worker($w, true))->all()]);
    }

    public function offer(Request $request, string $requestId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $d = $request->validate(['rows' => ['required', 'array', 'max:50'], 'rows.*.worker_id' => ['nullable', 'uuid'],
            'rows.*.skill' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'rows.*.day_rate' => self::MONEY,
            'terms' => ['nullable', 'string', 'max:1000', self::TEXT], 'valid_until' => ['required', 'date_format:Y-m-d']]);
        $workers = collect($d['rows'])->filter(fn ($r) => ($r['worker_id'] ?? '') !== '')->map(fn ($r) => ['worker_id' => $r['worker_id'], 'skill' => $r['skill'] ?? '',
            'day_rate' => ($r['day_rate'] ?? '') === '' ? null : $r['day_rate']])->values()->all();
        if ($workers === []) {
            return back()->withInput()->withErrors(['rows' => __('site.lw_pick_worker')]);
        }

        return $this->attempt(fn () => $this->labour->submitOffer($ctx->user, $ctx->actor, $requestId, ['workers' => $workers,
            'terms' => ($d['terms'] ?? '') === '' ? null : $d['terms'], 'valid_until' => $d['valid_until']]), __('site.lw_offer_sent'));
    }

    public function offers(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.lb.offers', ['offers' => $this->labour->myOffers($ctx->user, $ctx->actor)->map(fn (LabourOffer $o) => $this->present->offer($o)
            + ['request' => ['id' => $o->request->id, 'title' => $o->request->title, 'number' => $o->request->number, 'status' => $o->request->status,
                'start_date' => $o->request->start_date->toDateString()]])->all()]);
    }

    public function withdraw(Request $request, string $offerId): RedirectResponse
    {
        $ctx = $this->ctx($request);

        return $this->attempt(fn () => $this->labour->withdrawOffer($ctx->user, $ctx->actor, $offerId), __('site.bz_quote_withdrawn'));
    }

    // ------------------------------------------------------------ work

    public function work(Request $request, string $requestId): View
    {
        $ctx = $this->ctx($request);
        try {
            [$r, $mine, $assignments] = $this->labour->work($ctx->user, $ctx->actor, $requestId);
            abort_if($r->customer_actor_id === $ctx->actor->id, 404);
            $incidents = $this->changes->incidents($ctx->user, $ctx->actor, $requestId);
            $messages = $this->labour->messages($ctx->user, $ctx->actor, $mine->id);
        } catch (DomainException) {
            abort(404);
        }
        $workers = LabourWorker::query()->where('actor_id', $ctx->actor->id)->where('active', true)->orderBy('name')->get();

        return view('site.business.lb.work', [
            'r' => $this->present->request($r, false), 'offer' => $this->present->offer($mine->load('workers.worker')),
            'assignments' => $assignments->map(fn (LabourAssignment $a) => $this->present->assignment($a))->all(),
            'changes' => $this->changes->changes($r, $mine)->map(fn (LabourChange $c) => $this->present->change($c))->all(),
            'incidents' => $incidents->map(fn ($i) => $this->present->incident($i))->all(),
            'timesheet' => $this->labour->timesheet($assignments),
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $ctx->actor->id))->all(),
            'workers' => $workers->map(fn (LabourWorker $w) => $this->present->worker($w, true))->all(),
            'today' => today('Asia/Colombo')->toDateString(),
        ]);
    }

    public function attendance(Request $request, string $assignmentId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownAssignment($ctx, $assignmentId);
        $d = $request->validate(['work_date' => ['required', 'date_format:Y-m-d'], 'status' => ['required', Rule::in(array_keys(LabourService::DAY_SHARE))],
            'check_in' => ['nullable', 'date_format:H:i'], 'check_out' => ['nullable', 'date_format:H:i'],
            'overtime_hours' => ['nullable', 'string', 'regex:/^(\d|1[0-2])(\.(0|25|5|50|75))?$/'], 'note' => ['nullable', 'string', 'max:300', self::TEXT],
            'site_code' => ['nullable', 'string', 'regex:/^\d{6}$/']]);
        $d = array_filter($d, fn ($v) => $v !== null && $v !== '');

        return $this->attempt(fn () => $this->labour->recordAttendance($ctx->user, $ctx->actor, $assignmentId, $d), __('site.lw_day_saved'));
    }

    public function propose(Request $request, string $assignmentId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownAssignment($ctx, $assignmentId);
        $d = $request->validate(['kind' => ['required', Rule::in(['replacement', 'extension'])], 'reason' => ['required', 'string', 'min:3', 'max:500', self::TEXT],
            'new_worker_id' => ['nullable', 'required_if:kind,replacement', 'uuid'], 'from_date' => ['nullable', 'required_if:kind,replacement', 'date_format:Y-m-d'],
            'new_end_date' => ['nullable', 'required_if:kind,extension', 'date_format:Y-m-d']]);

        return $this->attempt(fn () => $this->changes->propose($ctx->user, $ctx->actor, $assignmentId, $d), __('site.lw_change_sent'));
    }

    public function decide(Request $request, string $changeId, string $decision): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $c = LabourChange::query()->find($changeId);
        abort_unless($c !== null && LabourAssignment::query()->whereKey($c->assignment_id)
            ->whereIn('offer_id', LabourOffer::query()->where('provider_actor_id', $ctx->actor->id)->select('id'))->exists(), 404);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return $this->attempt(fn () => $this->changes->decide($ctx->user, $ctx->actor, $changeId, $decision, $d['note'] ?? null), __('site.hw_done'));
    }

    public function incident(Request $request, string $requestId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(LabourOffer::query()->where('request_id', $requestId)->where('provider_actor_id', $ctx->actor->id)->where('status', 'accepted')->exists(), 404);
        $d = $request->validate(['kind' => ['required', Rule::in(LabourChangeService::INCIDENT_KINDS)], 'occurred_on' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT], 'action_taken' => ['nullable', 'string', 'max:1000', self::TEXT]]);

        return $this->attempt(fn () => $this->changes->reportIncident($ctx->user, $ctx->actor, $requestId, $d), __('site.lab_incident_sent'));
    }

    public function message(Request $request, string $offerId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        abort_unless(LabourOffer::query()->whereKey($offerId)->where('provider_actor_id', $ctx->actor->id)->exists(), 404);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->labour->send($ctx->user, $ctx->actor, $offerId, $d['body']), null);
    }

    private function ownAssignment(ActorContext $ctx, string $assignmentId): void
    {
        abort_unless(LabourAssignment::query()->whereKey($assignmentId)
            ->whereIn('offer_id', LabourOffer::query()->where('provider_actor_id', $ctx->actor->id)->select('id'))->exists(), 404);
    }

    // ------------------------------------------------------------ helpers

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
