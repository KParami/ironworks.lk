<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Materials\Models\MaterialMessage;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Models\MaterialStockMove;
use App\Domain\Materials\Services\MaterialPresenter;
use App\Domain\Materials\Services\MaterialService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Building materials (IW-093). Browsing is public; everything else acts for the profile in X-Actor-Id. */
class MaterialController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const QTY = ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'];

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    private const UNITS = ['piece', 'kg', 'ton', 'bag', 'sheet', 'length', 'm', 'm2', 'm3', 'litre', 'box', 'roll', 'set', 'cube'];

    public function __construct(private readonly MaterialService $materials, private readonly MaterialPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    private function l(): string
    {
        return app()->getLocale();
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'], 'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))],
            'q' => ['nullable', 'string', 'max:60'], 'in_stock' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->materials->search($f)->paginate(20);

        return response()->json(['data' => collect($page->items())->map(fn (MaterialProduct $p) => $this->present->product($p, $this->l()))->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** Up to four products side by side (IW-102). */
    public function compare(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:4'], 'ids.*' => ['uuid']]);
        [$items, $completed] = $this->materials->compare($d['ids']);

        return response()->json(['data' => array_map(fn (MaterialProduct $p) => $this->present->compared($p, $this->l(), $completed), $items)]);
    }

    public function show(string $productId): JsonResponse
    {
        return response()->json($this->present->product($this->materials->publicProduct($productId), $this->l()));
    }

    /** @return array<string, mixed> */
    private function productRules(): array
    {
        return [
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'name' => ['required', 'string', 'min:3', 'max:120', self::TEXT],
            'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT], 'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'brand' => ['nullable', 'string', 'max:60', self::TEXT], 'sku' => ['nullable', 'string', 'max:40', self::TEXT],
            'attributes' => ['nullable', 'array:'.implode(',', MaterialService::ATTRIBUTES)], 'attributes.*' => ['nullable', 'string', 'max:60', self::TEXT],
            'unit' => ['required', Rule::in(self::UNITS)], 'pricing' => ['required', Rule::in(['fixed', 'quote'])], 'price' => self::MONEY,
            'min_order' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/', 'not_regex:/^0+(\.0+)?$/'], 'low_stock_at' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'area' => ['nullable', 'string', 'max:60', self::TEXT],
            'collect' => ['nullable', 'boolean'], 'delivery_fee' => self::MONEY, 'delivery_note' => ['nullable', 'string', 'max:500', self::TEXT],
        ];
    }

    public function myProducts(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->materials->myProducts($ctx->user, $ctx->actor)->map(fn (MaterialProduct $p) => $this->present->product($p, $this->l(), true))->values()]);
    }

    public function myProduct(Request $request, string $productId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->product($this->materials->myProduct($ctx->user, $ctx->actor, $productId), $this->l(), true));
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->product($this->materials->saveProduct($ctx->user, $ctx->actor, null, $request->validate($this->productRules())), $this->l(), true), 201);
    }

    public function updateProduct(Request $request, string $productId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->product($this->materials->saveProduct($ctx->user, $ctx->actor, $productId, $request->validate($this->productRules())), $this->l(), true));
    }

    public function publish(Request $request, string $productId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $on = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];

        return response()->json($this->present->product($this->materials->publish($ctx->user, $ctx->actor, $productId, $on), $this->l(), true));
    }

    public function stock(Request $request, string $productId): JsonResponse
    {
        $ctx = $this->ctx($request);
        if ($request->isMethod('post')) {
            $d = $request->validate(['change' => ['required', 'string', 'regex:/^-?\d{1,11}(\.\d{1,3})?$/'],
                'reason' => ['required', Rule::in(['restock', 'adjust', 'return', 'damaged', 'count'])], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);
            $this->materials->adjustStock($ctx->user, $ctx->actor, $productId, $d['change'], $d['reason'], $d['note'] ?? null);
        }

        return response()->json(['data' => $this->materials->stockLedger($ctx->user, $ctx->actor, $productId)->map(fn (MaterialStockMove $m) => $this->present->move($m))->values()],
            $request->isMethod('post') ? 201 : 200);
    }

    // ------------------------------------------------------------ orders

    private function orderJson(Request $request, string $id, int $status = 200): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->order($this->materials->orderFor($ctx->user, $ctx->actor, $id), $this->l(), $ctx->actor->id), $status);
    }

    public function placeOrder(Request $request, string $productId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            'quantity' => self::QTY, 'fulfilment' => ['required', Rule::in(['collect', 'deliver'])],
            'site_district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'site_area' => ['nullable', 'string', 'max:60', self::TEXT],
            'needed_by' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:500', self::TEXT],
        ]);
        $o = $this->materials->order($ctx->user, $ctx->actor, $productId, $d);

        return $this->orderJson($request, $o->id, 201);
    }

    public function orders(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $side = $request->validate(['as' => ['nullable', Rule::in(['customer', 'supplier'])]])['as'] ?? 'customer';

        return response()->json(['data' => $this->materials->orders($ctx->user, $ctx->actor, $side)->map(fn (MaterialOrder $o) => $this->present->order($o, $this->l(), $ctx->actor->id))->values()]);
    }

    public function showOrder(Request $request, string $orderId): JsonResponse
    {
        return $this->orderJson($request, $orderId);
    }

    public function act(Request $request, string $orderId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$u, $a] = [$ctx->user, $ctx->actor];
        $reason = fn () => $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]])['reason'] ?? null;
        match ($action) {
            'confirm' => $this->materials->confirm($u, $a, $orderId),
            'decline' => $this->materials->decline($u, $a, $orderId, $reason()),
            'cancel' => $this->materials->cancel($u, $a, $orderId, $reason()),
            'preparing', 'ready', 'dispatched' => $this->materials->advance($u, $a, $orderId, $action),
            'deliveries' => (function () use ($request, $u, $a, $orderId) {
                $d = $request->validate(['quantity' => self::QTY, 'vehicle' => ['nullable', 'string', 'max:30', self::TEXT], 'note' => ['nullable', 'string', 'max:500', self::TEXT],
                    'line_id' => ['nullable', 'uuid']]);

                return $this->materials->recordDelivery($u, $a, $orderId, $d['quantity'], $d['vehicle'] ?? null, $d['note'] ?? null, $d['line_id'] ?? null);
            })(),
            'received' => $this->materials->confirmReceived($u, $a, $orderId),
            'issues' => $this->materials->reportIssue($u, $a, $orderId, $request->validate([
                'kind' => ['required', Rule::in(['wrong', 'damaged', 'missing', 'quality', 'other'])], 'quantity' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
                'description' => ['required', 'string', 'min:5', 'max:1000', self::TEXT], 'wants' => ['required', Rule::in(['replacement', 'refund', 'return', 'other'])], 'line_id' => ['nullable', 'uuid']])),
            default => throw new DomainException('not_found', 404),
        };

        return $this->orderJson($request, $orderId);
    }

    public function answerIssue(Request $request, string $issueId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500', self::TEXT]])['note'] ?? null;

        return response()->json($this->present->issue($this->materials->answerIssue($ctx->user, $ctx->actor, $issueId, $action === 'agree', $note)));
    }

    public function messages(Request $request, string $orderId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->materials->messages($ctx->user, $ctx->actor, $orderId)->map(fn (MaterialMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $orderId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return response()->json($this->present->message($this->materials->send($ctx->user, $ctx->actor, $orderId, $d['body']), $ctx->actor->id), 201);
    }
}
