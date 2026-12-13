<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Content\Services\LegalService;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Services\LeaseService;
use App\Domain\Property\Services\PropertyPresenter;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lease offers and records (IW-090). Acts for the profile in X-Actor-Id; only the two parties can see anything. */
class LeaseController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'];

    public function __construct(private readonly LeaseService $leases, private readonly PropertyPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    /** The current lease terms a seeker must acknowledge (published by staff in the admin). */
    public function terms(Request $request, LegalService $legal): JsonResponse
    {
        $d = $legal->current('lease_terms');
        $l = app()->getLocale();

        return response()->json($d === null ? ['published' => false] : ['published' => true, 'version' => $d->version, 'title' => $d->text('title', $l), 'body' => $d->text('body', $l)]);
    }

    public function sendOffer(Request $request, string $inquiryId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            'unit' => ['required', 'string', 'min:2', 'max:120', self::TEXT], 'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'],
            'rent' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'], 'rent_period' => ['required', Rule::in(['day', 'month', 'year'])],
            'payment_schedule' => ['required', 'string', 'min:3', 'max:300', self::TEXT], 'deposit' => self::MONEY, 'advance' => self::MONEY,
            'fees' => ['nullable', 'string', 'max:500', self::TEXT], 'inclusions' => ['nullable', 'string', 'max:500', self::TEXT],
            'restrictions' => ['nullable', 'string', 'max:500', self::TEXT], 'maintenance' => ['nullable', 'string', 'max:500', self::TEXT],
            'notice_days' => ['nullable', 'integer', 'min:1', 'max:730'], 'renewal' => ['nullable', 'string', 'max:500', self::TEXT],
            'conditions' => ['nullable', 'string', 'max:2000', self::TEXT], 'valid_until' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json($this->present->offer($this->leases->sendOffer($ctx->user, $ctx->actor, $inquiryId, $d)), 201);
    }

    public function offers(Request $request, string $inquiryId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->leases->offers($ctx->user, $ctx->actor, $inquiryId)->map(fn (PropertyLeaseOffer $o) => $this->present->offer($o))->values()]);
    }

    public function closeOffer(Request $request, string $offerId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->offer($this->leases->closeOffer($ctx->user, $ctx->actor, $offerId, $action)));
    }

    public function accept(Request $request, string $offerId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['version' => ['required', 'integer', 'min:1'], 'terms_version' => ['required', 'integer', 'min:1'], 'acknowledge' => ['required', 'accepted'],
            'locale' => ['nullable', Rule::in(['en', 'si', 'ta'])]]);
        $l = $this->leases->accept($ctx->user, $ctx->actor, $offerId, (int) $d['version'], (int) $d['terms_version'], $d['locale'] ?? app()->getLocale());

        return response()->json($this->present->lease($l->load(['offer', 'listing']), 'seeker'), 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->leases->myLeases($ctx->user, $ctx->actor)
            ->map(fn (PropertyLease $l) => $this->present->lease($l, $l->owner_actor_id === $ctx->actor->id ? 'owner' : 'seeker'))->values()]);
    }

    public function show(Request $request, string $leaseId): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$l, $side] = $this->leases->lease($ctx->user, $ctx->actor, $leaseId);

        return response()->json($this->present->lease($l, $side, true));
    }

    public function transition(Request $request, string $leaseId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]]);
        $this->leases->transition($ctx->user, $ctx->actor, $leaseId, $action, $d['reason'] ?? null);
        [$l, $side] = $this->leases->lease($ctx->user, $ctx->actor, $leaseId);

        return response()->json($this->present->lease($l, $side, true));
    }

    public function record(Request $request, string $leaseId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['kind' => ['required', Rule::in(LeaseService::EVENT_KINDS)], 'body' => ['required', 'string', 'min:2', 'max:2000', self::TEXT],
            'amount' => self::MONEY, 'event_date' => ['nullable', 'date_format:Y-m-d']]);
        $this->leases->record($ctx->user, $ctx->actor, $leaseId, $d);
        [$l, $side] = $this->leases->lease($ctx->user, $ctx->actor, $leaseId);

        return response()->json($this->present->lease($l, $side, true), 201);
    }
}
