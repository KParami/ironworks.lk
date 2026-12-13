<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialQuoteMessage;
use App\Domain\Materials\Models\MaterialRfq;
use App\Domain\Materials\Services\RfqPresenter;
use App\Domain\Materials\Services\RfqService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Material requests for quotation and supplier quote versions (IW-098). Everything acts for X-Actor-Id. */
class MaterialRfqController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'];

    private const QTY = ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,3})?$/'];

    public function __construct(private readonly RfqService $rfqs, private readonly RfqPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    /** @return array<string, mixed> */
    public static function rfqRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT], 'notes' => ['nullable', 'string', 'max:2000', self::TEXT],
            'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])], 'district' => ['required', Rule::in(array_keys(SriLankaGeo::DISTRICTS))],
            'town' => ['required', 'string', 'min:2', 'max:60', self::TEXT], 'site_access' => ['nullable', 'string', 'max:1000', self::TEXT],
            'required_by' => ['required', 'date_format:Y-m-d'], 'fulfilment' => ['required', Rule::in(['delivery', 'collection', 'either'])],
            'alternatives_allowed' => ['nullable', 'boolean'], 'closes_in_days' => ['nullable', 'integer', 'between:1,30'],
            'items' => ['required', 'array', 'min:1', 'max:'.RfqService::MAX_LINES],
            'items.*.category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'items.*.description' => ['required', 'string', 'min:3', 'max:300', self::TEXT],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,3})?$/'], 'items.*.unit' => ['required', Rule::in(RfqService::UNITS)],
        ];
    }

    /** @return array<string, mixed> */
    public static function quoteRules(): array
    {
        return [
            'valid_until' => ['required', 'date_format:Y-m-d'], 'available_from' => ['required', 'date_format:Y-m-d'],
            'fulfilment' => ['required', Rule::in(['delivery', 'collection'])],
            'delivery_fee' => self::MONEY, 'loading_fee' => self::MONEY, 'discount' => self::MONEY, 'tax' => self::MONEY,
            'tax_note' => ['nullable', 'string', 'max:120', self::TEXT], 'notes' => ['nullable', 'string', 'max:2000', self::TEXT],
            'lines' => ['required', 'array', 'min:1', 'max:'.RfqService::MAX_LINES], 'lines.*.item_id' => ['required', 'uuid'],
            'lines.*.available' => ['required', 'boolean'], 'lines.*.quantity' => self::QTY, 'lines.*.unit_price' => ['nullable', 'required_if:lines.*.available,true', ...array_slice(self::MONEY, 1)],
            'lines.*.offered_spec' => ['nullable', 'string', 'max:300', self::TEXT], 'lines.*.alternative' => ['nullable', 'boolean'],
        ];
    }

    // customer
    public function store(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->rfqs->create($ctx->user, $ctx->actor, $request->validate(self::rfqRules()));

        return response()->json($this->present->rfq($r, 'owner'), 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->rfqs->mine($ctx->user, $ctx->actor)->map(fn (MaterialRfq $r) => $this->present->rfq($r->load('items'), 'owner'))->values()]);
    }

    public function show(Request $request, string $rfqId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->rfqs->own($ctx->user, $ctx->actor, $rfqId);

        return response()->json($this->present->rfq($r, 'owner') + [
            'quotes' => $r->quotes->sortBy(fn (MaterialQuote $q) => (float) ($q->versions->last()?->total ?? PHP_INT_MAX))
                ->map(fn (MaterialQuote $q) => $this->present->quote($q, 'customer', false))->values()->all(),
        ]);
    }

    public function action(Request $request, string $rfqId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->rfq($this->rfqs->customerAction($ctx->user, $ctx->actor, $rfqId, $action)->load('items'), 'owner'));
    }

    public function accept(Request $request, string $rfqId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['version_id' => ['required', 'uuid']]);

        return response()->json($this->present->rfq($this->rfqs->accept($ctx->user, $ctx->actor, $rfqId, $d['version_id'])->load('items'), 'owner'));
    }

    // supplier
    public function feed(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $f = $request->validate(['district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))], 'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'],
            'page' => ['nullable', 'integer', 'min:1', 'max:200']]);
        $p = $this->rfqs->feed($ctx->user, $ctx->actor, $f)->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn (MaterialRfq $r) => $this->present->rfq($r, 'supplier'))->values(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function forSupplier(Request $request, string $rfqId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->rfqs->forSupplier($ctx->user, $ctx->actor, $rfqId);
        $mine = MaterialQuote::query()->where('rfq_id', $r->id)->where('supplier_actor_id', $ctx->actor->id)->with('versions.lines')->first();

        return response()->json($this->present->rfq($r, 'supplier', $mine?->status === 'accepted') + ['my_quote' => $mine === null ? null : $this->present->quote($mine, 'supplier', false)]);
    }

    public function submit(Request $request, string $rfqId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $q = $this->rfqs->submit($ctx->user, $ctx->actor, $rfqId, $request->validate(self::quoteRules()));

        return response()->json($this->present->quote($q->load('rfq.items'), 'supplier'), 201);
    }

    public function myQuotes(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->rfqs->myQuotes($ctx->user, $ctx->actor)->map(fn (MaterialQuote $q) => [
            'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'current_version' => $q->current_version,
            'total' => $q->versions->last()?->total, 'rfq' => ['id' => $q->rfq->id, 'number' => $q->rfq->number, 'title' => $q->rfq->title, 'status' => $q->rfq->status, 'town' => $q->rfq->town],
        ])->values()]);
    }

    public function withdraw(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $this->rfqs->withdraw($ctx->user, $ctx->actor, $quoteId);
        [$q, $side] = $this->rfqs->quote($ctx->user, $ctx->actor, $quoteId);

        return response()->json($this->present->quote($q, $side));
    }

    // both
    public function quote(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$q, $side] = $this->rfqs->quote($ctx->user, $ctx->actor, $quoteId);

        return response()->json($this->present->quote($q, $side));
    }

    public function messages(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->rfqs->messages($ctx->user, $ctx->actor, $quoteId)->map(fn (MaterialQuoteMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return response()->json($this->present->message($this->rfqs->send($ctx->user, $ctx->actor, $quoteId, $d['body']), $ctx->actor->id), 201);
    }
}
