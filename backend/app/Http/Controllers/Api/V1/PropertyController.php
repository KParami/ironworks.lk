<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyMessage;
use App\Domain\Property\Models\SavedSearch;
use App\Domain\Property\Services\PropertyPresenter;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Property\Services\SavedSearchService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Industrial property (IW-081). Search and listing pages are public and never contain the exact address or point.
 * Everything else acts for the profile in X-Actor-Id.
 */
class PropertyController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'];

    public function __construct(private readonly PropertyService $property, private readonly PropertyPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    // ------------------------------------------------------------ public

    /** Public search filters (also what a saved search may hold). Radius search uses the public, coarsened points. */
    public static function searchRules(): array
    {
        return [
            'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))], 'town' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'purpose' => ['nullable', Rule::in(['rent', 'lease'])],
            'min_area' => ['nullable', 'numeric', 'min:0'], 'max_area' => ['nullable', 'numeric', 'min:0'], 'max_rent' => ['nullable', 'numeric', 'min:0'],
            'period' => ['nullable', Rule::in(['day', 'month', 'year'])], 'three_phase' => ['nullable', 'boolean'], 'truck_access' => ['nullable', 'boolean'],
            'water' => ['nullable', 'boolean'], 'security' => ['nullable', 'boolean'], 'office' => ['nullable', 'boolean'], 'verified' => ['nullable', 'boolean'],
            'available_by' => ['nullable', 'date_format:Y-m-d'], 'q' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'required_with:lng,radius_km', 'numeric', 'between:5.8,10'], 'lng' => ['nullable', 'required_with:lat,radius_km', 'numeric', 'between:79.5,82'],
            'radius_km' => ['nullable', 'required_with:lat,lng', 'integer', 'between:2,100'],
            'sort' => ['nullable', Rule::in(['newest', 'area', 'price', 'distance'])],
        ];
    }

    public function search(Request $request): JsonResponse
    {
        $f = $request->validate(self::searchRules() + ['page' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $p = $this->property->search($f);

        return response()->json(['data' => collect($p->items())->map(fn (PropertyListing $l) => $this->present->listing($l))->values(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** Compare up to four published listings (WH-04). Public. */
    public function compare(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:4'], 'ids.*' => ['uuid']]);

        return response()->json(['data' => array_map(fn (PropertyListing $l) => $this->present->listing($l), $this->property->compare($d['ids']))]);
    }

    /** @return array<string, mixed> */
    private function presentSearch(SavedSearch $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'filters' => $s->filters, 'alerts' => $s->alerts,
            'last_alert_at' => $s->last_notified_at?->utc()->toIso8601ZuluString(), 'created_at' => $s->created_at->utc()->toIso8601ZuluString()];
    }

    public function savedSearches(Request $request, SavedSearchService $saved): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $saved->mine($ctx->user, $ctx->actor)->map(fn (SavedSearch $s) => $this->presentSearch($s))->values()]);
    }

    public function saveSearch(Request $request, SavedSearchService $saved): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60', 'not_regex:/[<>]/'], 'alerts' => ['nullable', 'boolean'], 'filters' => ['required', 'array']]);
        $filters = validator($d['filters'], self::searchRules())->validate();
        unset($filters['sort']);

        return response()->json($this->presentSearch($saved->create($ctx->user, $ctx->actor, $d['name'], $filters, $d['alerts'] ?? true)), 201);
    }

    public function updateSearch(Request $request, string $searchId, SavedSearchService $saved): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['name' => ['sometimes', 'string', 'min:2', 'max:60', 'not_regex:/[<>]/'], 'alerts' => ['sometimes', 'boolean']]);

        return response()->json($this->presentSearch($saved->update($ctx->user, $ctx->actor, $searchId, $d)));
    }

    public function deleteSearch(Request $request, string $searchId, SavedSearchService $saved): Response
    {
        $ctx = $this->ctx($request);
        $saved->delete($ctx->user, $ctx->actor, $searchId);

        return response()->noContent();
    }

    public function show(string $listingId): JsonResponse
    {
        return response()->json($this->present->listing($this->property->publicListing($listingId)));
    }

    // ------------------------------------------------------------ owner

    /** @return array<string, mixed> */
    private function listingRules(): array
    {
        return [
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'for_rent' => ['required', 'boolean'], 'for_lease' => ['required', 'boolean'],
            'lister' => ['nullable', Rule::in(['owner', 'agent'])], 'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT],
            'description' => ['required', 'string', 'min:20', 'max:5000', self::TEXT], 'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'town' => ['required', 'string', 'min:2', 'max:60', self::TEXT],
            'lat' => ['nullable', 'numeric', 'between:5.9,9.9'], 'lng' => ['nullable', 'numeric', 'between:79.6,81.95'],
            'exact_address' => ['nullable', 'string', 'max:300', self::TEXT],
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
        ];
    }

    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->property->myListings($ctx->user, $ctx->actor)->map(fn (PropertyListing $l) => $this->present->listing($l, true))->values()]);
    }

    public function ownShow(Request $request, string $listingId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->listing($this->property->ownListing($ctx->user, $ctx->actor, $listingId), true));
    }

    public function save(Request $request, ?string $listingId = null): JsonResponse
    {
        $ctx = $this->ctx($request);
        $l = $this->property->saveListing($ctx->user, $ctx->actor, $listingId, $request->validate($this->listingRules()));

        return response()->json($this->present->listing($l, true), $listingId === null ? 201 : 200);
    }

    public function ownerAction(Request $request, string $listingId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->listing($this->property->ownerAction($ctx->user, $ctx->actor, $listingId, $action), true));
    }

    public function occupancy(Request $request, string $listingId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['occupancy' => ['required', Rule::in(['available', 'under_negotiation', 'held', 'leased', 'unavailable'])]]);

        return response()->json($this->present->listing($this->property->setOccupancy($ctx->user, $ctx->actor, $listingId, $d['occupancy']), true));
    }

    public function received(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['listing' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->property->ownerInquiries($ctx->user, $ctx->actor, $d['listing'] ?? null)
            ->map(fn (PropertyInquiry $i) => $this->present->inquiry($i, 'owner'))->values()]);
    }

    // ------------------------------------------------------------ seeker

    public function favorites(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->property->favorites($ctx->user, $ctx->actor)->map(fn (PropertyListing $l) => $this->present->listing($l))->values()]);
    }

    public function favorite(Request $request, string $listingId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $this->property->favorite($ctx->user, $ctx->actor, $listingId, $request->isMethod('put'));

        return response()->json(['favorite' => $request->isMethod('put')]);
    }

    public function inquire(Request $request, string $listingId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            'purpose' => ['required', Rule::in(['rent', 'lease'])], 'area_needed' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'move_in' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'], 'duration_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'budget' => self::MONEY, 'intended_use' => ['required', 'string', 'min:3', 'max:300', self::TEXT], 'message' => ['nullable', 'string', 'max:2000', self::TEXT],
        ]);
        $i = $this->property->createInquiry($ctx->user, $ctx->actor, $listingId, $d);

        return response()->json($this->present->inquiry($i->load('listing'), 'seeker'), 201);
    }

    public function myInquiries(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->property->myInquiries($ctx->user, $ctx->actor)->map(fn (PropertyInquiry $i) => $this->present->inquiry($i, 'seeker'))->values()]);
    }

    // ------------------------------------------------------------ both sides of an inquiry

    public function inquiry(Request $request, string $inquiryId): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$i, $side] = $this->property->inquiry($ctx->user, $ctx->actor, $inquiryId);

        return response()->json($this->present->inquiry($i, $side));
    }

    public function inquiryAction(Request $request, string $inquiryId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['text' => ['nullable', 'string', 'max:2000', self::TEXT]]);
        $this->property->inquiryAction($ctx->user, $ctx->actor, $inquiryId, $action, $d['text'] ?? null);
        [$i, $side] = $this->property->inquiry($ctx->user, $ctx->actor, $inquiryId);

        return response()->json($this->present->inquiry($i, $side));
    }

    public function proposeViewing(Request $request, string $inquiryId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['starts_at' => ['required', 'date'], 'minutes' => ['nullable', 'integer', 'min:15', 'max:240']]);
        $v = $this->property->proposeViewing($ctx->user, $ctx->actor, $inquiryId, Carbon::parse($d['starts_at'])->utc(), (int) ($d['minutes'] ?? 60));

        return response()->json($this->present->viewing($v), 201);
    }

    public function viewingAction(Request $request, string $viewingId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT], 'starts_at' => ['nullable', 'date']]);
        $v = $this->property->viewingAction($ctx->user, $ctx->actor, $viewingId, $action, $d['reason'] ?? null,
            isset($d['starts_at']) ? Carbon::parse($d['starts_at'])->utc() : null);

        return response()->json($this->present->viewing($v));
    }

    public function messages(Request $request, string $inquiryId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->property->messages($ctx->user, $ctx->actor, $inquiryId)
            ->map(fn (PropertyMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $inquiryId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return response()->json($this->present->message($this->property->send($ctx->user, $ctx->actor, $inquiryId, $d['body']), $ctx->actor->id), 201);
    }
}
