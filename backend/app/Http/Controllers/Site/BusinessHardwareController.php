<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialRfq;
use App\Domain\Materials\Services\MaterialPresenter;
use App\Domain\Materials\Services\MaterialService;
use App\Domain\Materials\Services\RfqPresenter;
use App\Domain\Materials\Services\RfqService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Hardware on the website (IW-051c, SUR-04): the supplier side the app has — products with stock, the
 * orders customers place (confirm, prepare, hand over per line, answer problems, messages) and BOQ quote requests
 * (feed, line-by-line quote, versions, withdraw, messages). Behind the `portal` middleware; every action goes through
 * MaterialService / RfqService as that person for that profile, so stock holds, totals and limits are the app's.
 * Totals are never taken from the form: the server calculates them.
 */
class BusinessHardwareController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const QTY = ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'];

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    public const UNITS = ['piece', 'kg', 'ton', 'bag', 'sheet', 'length', 'm', 'm2', 'm3', 'litre', 'box', 'roll', 'set', 'cube'];

    public function __construct(private readonly MaterialService $materials, private readonly MaterialPresenter $present,
        private readonly RfqService $rfqs, private readonly RfqPresenter $rfqPresent) {}

    private function ctx(Request $request): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        abort_unless($ctx->actor->roles->contains(fn ($r) => $r->role === Role::MaterialSupplier
            && in_array($r->status, ['active', 'pending_verification'], true)), 404);

        return $ctx;
    }

    private function moduleOn(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('materials', 'provider'), 404);
    }

    // ------------------------------------------------------------ products

    public function products(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.hw.products', ['products' => $this->materials->myProducts($ctx->user, $ctx->actor)
            ->map(fn (MaterialProduct $p) => $this->present->product($p, App::getLocale(), true))->all()]);
    }

    public function newProduct(Request $request, CategoryService $categories): View
    {
        $this->ctx($request);
        $this->moduleOn();

        return view('site.business.hw.product', $this->formData($categories) + ['p' => null, 'moves' => []]);
    }

    public function product(Request $request, CategoryService $categories, string $productId): View
    {
        $ctx = $this->ctx($request);
        try {
            $p = $this->materials->myProduct($ctx->user, $ctx->actor, $productId);
            $moves = $this->materials->stockLedger($ctx->user, $ctx->actor, $productId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.hw.product', $this->formData($categories) + ['p' => $this->present->product($p, App::getLocale(), true),
            'moves' => $moves->map(fn ($m) => $this->present->move($m))->all()]);
    }

    /** @return array<string, mixed> */
    private function formData(CategoryService $categories): array
    {
        return ['families' => $categories->tree(App::getLocale(), 'materials'), 'districts' => SriLankaGeo::DISTRICTS, 'units' => self::UNITS,
            'attributes' => MaterialService::ATTRIBUTES];
    }

    public function saveProduct(Request $request, ?string $productId = null): RedirectResponse
    {
        $ctx = $this->ctx($request);
        if ($productId === null) {
            $this->moduleOn();
        }
        $d = $request->validate([
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'], 'name' => ['required', 'string', 'min:3', 'max:120', self::TEXT],
            'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT], 'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'brand' => ['nullable', 'string', 'max:60', self::TEXT], 'sku' => ['nullable', 'string', 'max:40', self::TEXT],
            'attributes' => ['nullable', 'array:'.implode(',', MaterialService::ATTRIBUTES)], 'attributes.*' => ['nullable', 'string', 'max:60', self::TEXT],
            'unit' => ['required', Rule::in(self::UNITS)], 'pricing' => ['required', Rule::in(['fixed', 'quote'])], 'price' => self::MONEY,
            'min_order' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/', 'not_regex:/^0+(\.0+)?$/'], 'low_stock_at' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'area' => ['nullable', 'string', 'max:60', self::TEXT],
            'collect' => ['nullable', 'boolean'], 'delivery_fee' => self::MONEY, 'delivery_note' => ['nullable', 'string', 'max:500', self::TEXT],
        ]);
        // Empty form fields mean "not set", as in the app.
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $d['attributes'] = array_filter($d['attributes'] ?? [], fn ($v) => $v !== null && $v !== '');
        $d['collect'] = (bool) ($d['collect'] ?? false);
        try {
            $p = $this->materials->saveProduct($ctx->user, $ctx->actor, $productId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.biz.hw.product', $p->id)->with('status', __('site.bz_saved'));
    }

    public function publish(Request $request, string $productId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $on = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];

        return $this->attempt(fn () => $this->materials->publish($ctx->user, $ctx->actor, $productId, $on), __('site.bz_saved'));
    }

    public function stock(Request $request, string $productId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['change' => ['required', 'string', 'regex:/^-?\d{1,11}(\.\d{1,3})?$/', 'not_regex:/^-?0+(\.0+)?$/'],
            'reason' => ['required', Rule::in(['restock', 'adjust', 'return', 'damaged', 'count'])], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return $this->attempt(fn () => $this->materials->adjustStock($ctx->user, $ctx->actor, $productId, $d['change'], $d['reason'], $d['note'] ?? null),
            __('site.hw_stock_saved'));
    }

    // ------------------------------------------------------------ orders

    public function orders(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.hw.orders', ['orders' => $this->materials->orders($ctx->user, $ctx->actor, 'supplier')
            ->map(fn (MaterialOrder $o) => $this->present->order($o, App::getLocale(), $ctx->actor->id))->all()]);
    }

    public function order(Request $request, string $orderId): View
    {
        $ctx = $this->ctx($request);
        try {
            $o = $this->materials->orderFor($ctx->user, $ctx->actor, $orderId);
            abort_unless($o->supplier_actor_id === $ctx->actor->id, 404);
            $messages = $this->materials->messages($ctx->user, $ctx->actor, $orderId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.hw.order', ['o' => $this->present->order($o, App::getLocale(), $ctx->actor->id),
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $ctx->actor->id))->all()]);
    }

    public function act(Request $request, string $orderId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        [$u, $a] = [$ctx->user, $ctx->actor];
        $this->supplierOrder($ctx, $orderId);
        $reason = fn () => $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]])['reason'] ?? null;
        $delivery = fn () => $request->validate(['quantity' => self::QTY, 'vehicle' => ['nullable', 'string', 'max:30', self::TEXT],
            'note' => ['nullable', 'string', 'max:500', self::TEXT], 'line_id' => ['nullable', 'uuid']]);

        return match ($action) {
            'confirm' => $this->attempt(fn () => $this->materials->confirm($u, $a, $orderId), __('site.hw_done')),
            'decline' => (function () use ($reason, $u, $a, $orderId) {
                $r = $reason();

                return $this->attempt(fn () => $this->materials->decline($u, $a, $orderId, $r), __('site.hw_done'));
            })(),
            'preparing', 'ready', 'dispatched' => $this->attempt(fn () => $this->materials->advance($u, $a, $orderId, $action), __('site.hw_done')),
            'deliveries' => (function () use ($delivery, $u, $a, $orderId) {
                $d = $delivery();

                return $this->attempt(fn () => $this->materials->recordDelivery($u, $a, $orderId, $d['quantity'], $d['vehicle'] ?? null, $d['note'] ?? null,
                    $d['line_id'] ?? null), __('site.hw_done'));
            })(),
            default => abort(404),
        };
    }

    public function answerIssue(Request $request, string $issueId, string $answer): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500', self::TEXT]])['note'] ?? null;

        return $this->attempt(fn () => $this->materials->answerIssue($ctx->user, $ctx->actor, $issueId, $answer === 'agree', $note), __('site.hw_done'));
    }

    public function orderMessage(Request $request, string $orderId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        $this->supplierOrder($ctx, $orderId);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->materials->send($ctx->user, $ctx->actor, $orderId, $d['body']), null);
    }

    /** The supplier pages only ever act on orders where this profile is the supplier (a customer order of the same profile is 404 here). */
    private function supplierOrder(ActorContext $ctx, string $orderId): void
    {
        abort_unless(MaterialOrder::query()->whereKey($orderId)->where('supplier_actor_id', $ctx->actor->id)->exists(), 404);
    }

    // ------------------------------------------------------------ BOQ quote requests

    public function boq(Request $request): View
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $error = null;
        $page = null;
        try {
            $page = $this->rfqs->feed($ctx->user, $ctx->actor, [])->paginate(20)->withQueryString();
        } catch (DomainException $e) {
            $error = $e->errorCode;
        }
        $ids = $page === null ? [] : collect($page->items())->pluck('id')->all();
        $mine = MaterialQuote::query()->where('supplier_actor_id', $ctx->actor->id)->whereIn('rfq_id', $ids)->pluck('status', 'rfq_id');

        return view('site.business.hw.boq', ['page' => $page, 'error' => $error, 'mine' => $mine,
            'items' => $page === null ? [] : collect($page->items())->map(fn (MaterialRfq $r) => $this->rfqPresent->rfq($r, 'supplier'))->all()]);
    }

    public function boqRequest(Request $request, string $rfqId): View
    {
        $ctx = $this->ctx($request);
        try {
            $r = $this->rfqs->forSupplier($ctx->user, $ctx->actor, $rfqId);
        } catch (DomainException $e) {
            abort($e->status === 404 ? 404 : 403);
        }
        $mine = MaterialQuote::query()->where('rfq_id', $r->id)->where('supplier_actor_id', $ctx->actor->id)->with('versions.lines')->first();

        return view('site.business.hw.boq_request', ['r' => $this->rfqPresent->rfq($r, 'supplier', $mine?->status === 'accepted'),
            'q' => $mine === null ? null : $this->rfqPresent->quote($mine, 'supplier', false)]);
    }

    public function boqQuote(Request $request, string $rfqId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $d = $request->validate([
            'valid_until' => ['required', 'date_format:Y-m-d'], 'available_from' => ['required', 'date_format:Y-m-d'],
            'fulfilment' => ['required', Rule::in(['delivery', 'collection'])],
            'delivery_fee' => self::MONEY, 'loading_fee' => self::MONEY, 'discount' => self::MONEY, 'tax' => self::MONEY,
            'tax_note' => ['nullable', 'string', 'max:120', self::TEXT], 'notes' => ['nullable', 'string', 'max:2000', self::TEXT],
            'lines' => ['required', 'array', 'min:1', 'max:'.RfqService::MAX_LINES], 'lines.*.item_id' => ['required', 'uuid'],
            'lines.*.available' => ['required', 'boolean'], 'lines.*.quantity' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'lines.*.unit_price' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'lines.*.offered_spec' => ['nullable', 'string', 'max:300', self::TEXT], 'lines.*.alternative' => ['nullable', 'boolean'],
        ]);
        foreach ($d['lines'] as $i => $l) {
            if ((bool) $l['available'] && (($l['quantity'] ?? '') === '' || ($l['unit_price'] ?? '') === '')) {
                return back()->withInput()->withErrors(["lines.$i.unit_price" => __('site.hw_line_needs_price')]);
            }
        }
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $d['lines'] = array_values(array_map(fn ($l) => [
            'item_id' => $l['item_id'], 'available' => (bool) $l['available'],
            'quantity' => ($l['quantity'] ?? '') === '' ? '0' : $l['quantity'], 'unit_price' => ($l['unit_price'] ?? '') === '' ? null : $l['unit_price'],
            'offered_spec' => ($l['offered_spec'] ?? '') === '' ? null : $l['offered_spec'], 'alternative' => (bool) ($l['alternative'] ?? false),
        ], $d['lines']));

        return $this->attempt(fn () => $this->rfqs->submit($ctx->user, $ctx->actor, $rfqId, $d), __('site.bz_quote_sent'));
    }

    public function boqQuotes(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.hw.boq_quotes', ['quotes' => $this->rfqs->myQuotes($ctx->user, $ctx->actor)->map(fn (MaterialQuote $q) => [
            'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'current_version' => $q->current_version, 'total' => $q->versions->last()?->total,
            'rfq' => ['id' => $q->rfq->id, 'number' => $q->rfq->number, 'title' => $q->rfq->title, 'status' => $q->rfq->status, 'town' => $q->rfq->town],
        ])->all()]);
    }

    public function boqThread(Request $request, string $quoteId): View
    {
        $ctx = $this->ctx($request);
        try {
            [$q, $side] = $this->rfqs->quote($ctx->user, $ctx->actor, $quoteId);
            abort_unless($side === 'supplier', 404);
            $messages = $this->rfqs->messages($ctx->user, $ctx->actor, $quoteId);
        } catch (DomainException) {
            abort(404);
        }
        $order = $q->status === 'accepted' ? MaterialOrder::query()->where('rfq_id', $q->rfq_id)->where('supplier_actor_id', $ctx->actor->id)->value('id') : null;

        return view('site.business.hw.boq_thread', ['q' => $this->rfqPresent->quote($q, 'supplier'), 'orderId' => $order,
            'messages' => $messages->map(fn ($m) => $this->rfqPresent->message($m, $ctx->actor->id))->all()]);
    }

    public function boqWithdraw(Request $request, string $quoteId): RedirectResponse
    {
        $ctx = $this->ctx($request);

        return $this->attempt(fn () => $this->rfqs->withdraw($ctx->user, $ctx->actor, $quoteId), __('site.bz_quote_withdrawn'));
    }

    public function boqMessage(Request $request, string $quoteId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        abort_unless(MaterialQuote::query()->whereKey($quoteId)->where('supplier_actor_id', $ctx->actor->id)->exists(), 404);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->rfqs->send($ctx->user, $ctx->actor, $quoteId, $d['body']), null);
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
