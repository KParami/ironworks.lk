<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyViewing;
use App\Domain\Property\Services\LeaseService;
use App\Domain\Property\Services\PropertyPresenter;
use App\Domain\Property\Services\PropertyService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Warehouse rent / lease on the website (IW-051f, SUR-04): the owner side the app has — listings (draft,
 * submit for review, withdraw, re-confirm, occupancy), inquiries (answer, ask for details, decline, share the exact
 * address, viewings, messages), lease offers (send new versions, withdraw) and lease records (confirm/decline,
 * records, cancel). Behind the `portal` middleware; every action goes through PropertyService / LeaseService as that
 * person for that profile. The seeker is shown only by the name the service gives; never a phone or NIC.
 */
class BusinessPropertyController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'];

    public function __construct(private readonly PropertyService $property, private readonly PropertyPresenter $present, private readonly LeaseService $leases) {}

    private function ctx(Request $request): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        abort_unless($ctx->actor->roles->contains(fn ($r) => $r->role === Role::PropertyProvider
            && in_array($r->status, ['active', 'pending_verification'], true)), 404);

        return $ctx;
    }

    private function moduleOn(string $module = 'property'): void
    {
        abort_unless(app(FeatureGate::class)->enabled($module, 'provider'), 404);
    }

    // ------------------------------------------------------------ listings

    public function listings(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.pr.listings', ['listings' => $this->property->myListings($ctx->user, $ctx->actor)
            ->map(fn (PropertyListing $l) => $this->present->listing($l, true))->all()]);
    }

    public function newListing(Request $request, CategoryService $categories): View
    {
        $this->ctx($request);
        $this->moduleOn();

        return view('site.business.pr.listing', ['l' => null, 'families' => $categories->tree(app()->getLocale(), 'property'), 'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function listing(Request $request, CategoryService $categories, string $listingId): View
    {
        $ctx = $this->ctx($request);
        try {
            $l = $this->property->ownListing($ctx->user, $ctx->actor, $listingId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.pr.listing', ['l' => $this->present->listing($l, true), 'families' => $categories->tree(app()->getLocale(), 'property'),
            'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function saveListing(Request $request, ?string $listingId = null): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $d = $request->validate([
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'for_rent' => ['nullable', 'boolean'], 'for_lease' => ['nullable', 'boolean'],
            'lister' => ['nullable', Rule::in(['owner', 'agent'])], 'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT],
            'description' => ['required', 'string', 'min:20', 'max:5000', self::TEXT],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'town' => ['required', 'string', 'min:2', 'max:60', self::TEXT],
            'exact_address' => ['nullable', 'string', 'max:300', self::TEXT], 'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'lat' => ['nullable', 'numeric', 'between:5.9,9.9', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:79.6,81.95', 'required_with:lat'],
            'floor_area' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'area_unit' => ['nullable', Rule::in(['sqft', 'sqm'])],
            'land_area' => ['nullable', 'numeric', 'gt:0', 'max:9999999'], 'land_unit' => ['nullable', Rule::in(['perches', 'acres', 'sqm'])],
            'clear_height_m' => ['nullable', 'numeric', 'gt:0', 'max:100'], 'road_width_ft' => ['nullable', 'numeric', 'gt:0', 'max:500'],
            'truck_access' => ['nullable', 'boolean'], 'loading_docks' => ['nullable', 'integer', 'min:0', 'max:200'],
            'floor_capacity' => ['nullable', 'string', 'max:120', self::TEXT], 'three_phase' => ['nullable', 'boolean'], 'power_kva' => ['nullable', 'integer', 'min:1', 'max:60000'],
            'water' => ['nullable', 'boolean'], 'security' => ['nullable', 'boolean'], 'fire_safety' => ['nullable', 'string', 'max:300', self::TEXT],
            'parking' => ['nullable', 'integer', 'min:0', 'max:5000'], 'office' => ['nullable', 'boolean'], 'toilets' => ['nullable', 'integer', 'min:0', 'max:500'],
            'condition' => ['nullable', Rule::in(['new', 'good', 'fair', 'needs_work'])], 'permitted_uses' => ['nullable', 'string', 'max:500', self::TEXT],
            'accessibility' => ['nullable', 'string', 'max:300', self::TEXT], 'available_from' => ['required', 'date_format:Y-m-d'],
            'exclusive_viewings' => ['nullable', 'boolean'],
            'price_period' => ['required', Rule::in(['day', 'month', 'year', 'negotiable'])], 'rent' => self::MONEY, 'deposit' => self::MONEY,
            'advance' => self::MONEY, 'service_charge' => self::MONEY, 'utilities' => ['nullable', 'string', 'max:300', self::TEXT],
            'taxes_note' => ['nullable', 'string', 'max:300', self::TEXT], 'min_lease_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'notice_days' => ['nullable', 'integer', 'min:1', 'max:730'], 'renewal_terms' => ['nullable', 'string', 'max:500', self::TEXT],
        ]);
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        foreach (['for_rent', 'for_lease', 'truck_access', 'three_phase', 'water', 'security', 'office', 'exclusive_viewings'] as $b) {
            $d[$b] = (bool) ($d[$b] ?? false);
        }
        try {
            $l = $this->property->saveListing($ctx->user, $ctx->actor, $listingId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.biz.pr.listing', $l->id)->with('status', __('site.bz_saved'));
    }

    public function listingAction(Request $request, string $listingId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();

        return $this->attempt(fn () => $this->property->ownerAction($ctx->user, $ctx->actor, $listingId, $action), __('site.prw_action_'.$action));
    }

    public function occupancy(Request $request, string $listingId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['occupancy' => ['required', Rule::in(['available', 'under_negotiation', 'held', 'leased', 'unavailable'])]]);

        return $this->attempt(fn () => $this->property->setOccupancy($ctx->user, $ctx->actor, $listingId, $d['occupancy']), __('site.bz_saved'));
    }

    // ------------------------------------------------------------ inquiries and viewings

    public function inquiries(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.pr.inquiries', ['inquiries' => $this->property->ownerInquiries($ctx->user, $ctx->actor, null)
            ->map(fn (PropertyInquiry $i) => $this->present->inquiry($i, 'owner'))->all()]);
    }

    public function inquiry(Request $request, string $inquiryId): View
    {
        $ctx = $this->ctx($request);
        try {
            [$i, $side] = $this->property->inquiry($ctx->user, $ctx->actor, $inquiryId);
            abort_unless($side === 'owner', 404);
            $messages = $this->property->messages($ctx->user, $ctx->actor, $inquiryId);
            $offers = $this->leases->offers($ctx->user, $ctx->actor, $inquiryId);
        } catch (DomainException) {
            abort(404);
        }
        $lease = PropertyLease::query()->whereIn('offer_id', PropertyLeaseOffer::query()->where('inquiry_id', $i->id)->select('id'))->value('id');

        return view('site.business.pr.inquiry', ['i' => $this->present->inquiry($i, 'owner'), 'leaseId' => $lease,
            'leaseOn' => app(FeatureGate::class)->enabled('lease', 'provider'),
            'offers' => $offers->map(fn (PropertyLeaseOffer $o) => $this->present->offer($o))->all(),
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $ctx->actor->id))->all()]);
    }

    public function inquiryAction(Request $request, string $inquiryId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownInquiry($ctx, $inquiryId);
        $d = $request->validate(['text' => ['nullable', 'string', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->property->inquiryAction($ctx->user, $ctx->actor, $inquiryId, $action, ($d['text'] ?? '') === '' ? null : $d['text']),
            __('site.hw_done'));
    }

    public function proposeViewing(Request $request, string $inquiryId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $this->ownInquiry($ctx, $inquiryId);
        $d = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'minutes' => ['nullable', 'integer', 'min:15', 'max:240']]);

        return $this->attempt(fn () => $this->property->proposeViewing($ctx->user, $ctx->actor, $inquiryId, $this->local($d['starts_at']), (int) ($d['minutes'] ?? 60)),
            __('site.hw_done'));
    }

    public function viewingAction(Request $request, string $viewingId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $v = PropertyViewing::query()->find($viewingId);
        abort_unless($v !== null, 404);
        $this->ownInquiry($ctx, $v->inquiry_id);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT], 'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i']]);

        return $this->attempt(fn () => $this->property->viewingAction($ctx->user, $ctx->actor, $viewingId, $action, ($d['reason'] ?? '') === '' ? null : $d['reason'],
            ($d['starts_at'] ?? null) === null ? null : $this->local($d['starts_at'])), __('site.hw_done'));
    }

    public function message(Request $request, string $inquiryId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        $this->ownInquiry($ctx, $inquiryId);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->property->send($ctx->user, $ctx->actor, $inquiryId, $d['body']), null);
    }

    // ------------------------------------------------------------ lease offers and records

    public function sendOffer(Request $request, string $inquiryId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn('lease');
        $this->ownInquiry($ctx, $inquiryId);
        $d = $request->validate([
            'unit' => ['required', 'string', 'min:2', 'max:120', self::TEXT], 'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'],
            'rent' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'], 'rent_period' => ['required', Rule::in(['day', 'month', 'year'])],
            'payment_schedule' => ['required', 'string', 'min:3', 'max:300', self::TEXT], 'deposit' => self::MONEY, 'advance' => self::MONEY,
            'fees' => ['nullable', 'string', 'max:500', self::TEXT], 'inclusions' => ['nullable', 'string', 'max:500', self::TEXT],
            'restrictions' => ['nullable', 'string', 'max:500', self::TEXT], 'maintenance' => ['nullable', 'string', 'max:500', self::TEXT],
            'notice_days' => ['nullable', 'integer', 'min:1', 'max:730'], 'renewal' => ['nullable', 'string', 'max:500', self::TEXT],
            'conditions' => ['nullable', 'string', 'max:2000', self::TEXT], 'valid_until' => ['required', 'date_format:Y-m-d'],
        ]);
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);

        return $this->attempt(fn () => $this->leases->sendOffer($ctx->user, $ctx->actor, $inquiryId, $d), __('site.prw_offer_sent'));
    }

    public function withdrawOffer(Request $request, string $offerId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $o = PropertyLeaseOffer::query()->find($offerId);
        abort_unless($o !== null, 404);
        $this->ownInquiry($ctx, $o->inquiry_id);

        return $this->attempt(fn () => $this->leases->closeOffer($ctx->user, $ctx->actor, $offerId, 'withdraw'), __('site.hw_done'));
    }

    public function leasesList(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.pr.leases', ['leases' => $this->leases->myLeases($ctx->user, $ctx->actor)
            ->filter(fn (PropertyLease $l) => $l->owner_actor_id === $ctx->actor->id)
            ->map(fn (PropertyLease $l) => $this->present->lease($l, 'owner'))->values()->all()]);
    }

    public function lease(Request $request, string $leaseId): View
    {
        $ctx = $this->ctx($request);
        try {
            [$l, $side] = $this->leases->lease($ctx->user, $ctx->actor, $leaseId);
            abort_unless($side === 'owner', 404);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.pr.lease', ['l' => $this->present->lease($l, 'owner', true), 'inquiryId' => $l->offer->inquiry_id]);
    }

    public function leaseTransition(Request $request, string $leaseId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownLease($ctx, $leaseId);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return $this->attempt(fn () => $this->leases->transition($ctx->user, $ctx->actor, $leaseId, $action, ($d['reason'] ?? '') === '' ? null : $d['reason']),
            __('site.hw_done'));
    }

    public function leaseRecord(Request $request, string $leaseId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownLease($ctx, $leaseId);
        $d = $request->validate(['kind' => ['required', Rule::in(LeaseService::EVENT_KINDS)], 'body' => ['required', 'string', 'min:2', 'max:2000', self::TEXT],
            'amount' => self::MONEY, 'event_date' => ['nullable', 'date_format:Y-m-d']]);
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);

        return $this->attempt(fn () => $this->leases->record($ctx->user, $ctx->actor, $leaseId, $d), __('site.bz_saved'));
    }

    // ------------------------------------------------------------ helpers

    private function local(string $v): Carbon
    {
        return Carbon::createFromFormat('Y-m-d\TH:i', $v, 'Asia/Colombo')->utc();
    }

    private function ownInquiry(ActorContext $ctx, string $inquiryId): void
    {
        abort_unless(PropertyInquiry::query()->whereKey($inquiryId)
            ->whereIn('listing_id', PropertyListing::query()->where('actor_id', $ctx->actor->id)->select('id'))->exists(), 404);
    }

    private function ownLease(ActorContext $ctx, string $leaseId): void
    {
        abort_unless(PropertyLease::query()->whereKey($leaseId)->where('owner_actor_id', $ctx->actor->id)->exists(), 404);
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
