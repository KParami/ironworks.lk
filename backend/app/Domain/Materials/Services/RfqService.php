<?php

namespace App\Domain\Materials\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialOrderLine;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialQuoteLine;
use App\Domain\Materials\Models\MaterialQuoteMessage;
use App\Domain\Materials\Models\MaterialQuoteVersion;
use App\Domain\Materials\Models\MaterialRfq;
use App\Domain\Materials\Models\MaterialRfqItem;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Building materials, part 2 (IW-098, FR-MAT-04/05): requests for quotation with several lines (a BOQ) and supplier
 * quotes as immutable versions. The customer accepts one exact, still-valid version; the database allows only one
 * accepted quote per request. The site access note is shown only to the supplier whose quote is accepted.
 * Payment is between customer and supplier — the platform never holds it.
 */
class RfqService
{
    public const UNITS = ['piece', 'kg', 'ton', 'bag', 'sheet', 'length', 'm', 'm2', 'm3', 'litre', 'box', 'roll', 'set', 'cube'];

    public const MAX_LINES = 50;

    public const MAX_VALID_DAYS = 60;

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ customer

    /** @param array<string, mixed> $d */
    public function create(User $user, Actor $actor, array $d): MaterialRfq
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        if (! isset(SriLankaGeo::DISTRICTS[$d['district']])) {
            throw new DomainException('materials.invalid_district', 422);
        }
        $requiredBy = Carbon::parse($d['required_by'], 'Asia/Colombo')->startOfDay();
        if ($requiredBy->lt(now('Asia/Colombo')->addDay()->startOfDay())) {
            throw new DomainException('materials.rfq_date', 422);
        }
        $items = array_values($d['items']);
        if ($items === [] || count($items) > self::MAX_LINES) {
            throw new DomainException('materials.rfq_lines', 422);
        }
        $categories = Category::query()->where('module', 'materials')->where('level', 'leaf')->where('enabled', true)
            ->whereIn('code', array_column($items, 'category'))->pluck('id', 'code');
        foreach ($items as $it) {
            if (! isset($categories[$it['category']])) {
                throw new DomainException('materials.invalid_category', 422);
            }
        }
        $max = (int) $this->config->effectiveValues()['materials.max_open_rfqs'];
        $days = (int) ($d['closes_in_days'] ?? 7);
        $closes = now()->addDays($days);
        $endOfRequired = $requiredBy->copy()->endOfDay();
        if ($closes->gt($endOfRequired)) {
            $closes = $endOfRequired->utc();
        }

        $r = DB::transaction(function () use ($user, $actor, $d, $items, $categories, $max, $closes) {
            // Serialise per customer so the open-request limit cannot be passed by parallel requests.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['rfq:'.$actor->id]);
            if (MaterialRfq::query()->where('customer_actor_id', $actor->id)->where('status', 'open')->count() >= $max) {
                throw new DomainException('materials.too_many_rfqs', 409);
            }
            $r = new MaterialRfq;
            $r->forceFill([
                'number' => 'RFQ-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'customer_actor_id' => $actor->id, 'created_by_user_id' => $user->id,
                'title' => trim((string) $d['title']), 'notes' => $this->nullable($d['notes'] ?? null), 'source_locale' => $d['source_locale'] ?? app()->getLocale(),
                'district' => $d['district'], 'town' => trim((string) $d['town']), 'site_access' => $this->nullable($d['site_access'] ?? null),
                'required_by' => $d['required_by'], 'fulfilment' => $d['fulfilment'], 'alternatives_allowed' => (bool) ($d['alternatives_allowed'] ?? false),
                'status' => 'open', 'closes_at' => $closes,
            ])->save();
            foreach ($items as $i => $it) {
                (new MaterialRfqItem)->forceFill([
                    'rfq_id' => $r->id, 'line_no' => $i + 1, 'category_id' => $categories[$it['category']], 'description' => trim((string) $it['description']),
                    'quantity' => Quantity::normal((string) $it['quantity']), 'unit' => $it['unit'],
                ])->save();
            }

            return $r;
        });
        $this->audit->record('material_rfq.created', $user, $r, ['lines' => count($items)]);
        $this->notifyMatchingSuppliers($r);

        return $r->load('items');
    }

    /** @return Collection<int, MaterialRfq> */
    public function mine(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return MaterialRfq::query()->where('customer_actor_id', $actor->id)->withCount(['quotes' => fn ($q) => $q->where('status', '!=', 'withdrawn')])
            ->latest()->limit(100)->get();
    }

    /** The customer's own request with every quote and version. */
    public function own(User $user, Actor $actor, string $id): MaterialRfq
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return MaterialRfq::query()->where('customer_actor_id', $actor->id)->with(['items', 'quotes' => fn ($q) => $q->where('status', '!=', 'withdrawn')->with('versions.lines')])
            ->find($id) ?? throw new DomainException('not_found', 404);
    }

    /** close (stop new quotes early) | cancel (no award will follow). */
    public function customerAction(User $user, Actor $actor, string $id, string $action): MaterialRfq
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        $r = DB::transaction(function () use ($actor, $id, $action) {
            $r = MaterialRfq::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            $allowed = $action === 'close' ? ['open'] : ['open', 'closed'];
            if (! in_array($r->status, $allowed, true)) {
                throw new DomainException('materials.rfq_state', 409);
            }
            $r->forceFill(['status' => $action === 'close' ? 'closed' : 'cancelled'] + ($action === 'close' ? ['closes_at' => now()] : []))->save();
            if ($action === 'cancel') {
                MaterialQuote::query()->where('rfq_id', $r->id)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
            }

            return $r;
        });
        $this->audit->record('material_rfq.'.$action, $user, $r, []);
        if ($action === 'cancel') {
            $this->notifySuppliers($r, 'material_quote_update', ['outcome' => 'cancelled']);
        }

        return $r;
    }

    /** Accept one exact, current and still valid version. Everything else on the request is declined. */
    public function accept(User $user, Actor $actor, string $rfqId, string $versionId): MaterialRfq
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        $r = DB::transaction(function () use ($user, $actor, $rfqId, $versionId) {
            $r = MaterialRfq::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($rfqId) ?? throw new DomainException('not_found', 404);
            if (! in_array($r->status, ['open', 'closed'], true)) {
                throw new DomainException('materials.rfq_state', 409);
            }
            $v = MaterialQuoteVersion::query()->find($versionId);
            $q = $v === null ? null : MaterialQuote::query()->lockForUpdate()->find($v->quote_id);
            if ($v === null || $q === null || $q->rfq_id !== $r->id) {
                throw new DomainException('not_found', 404);
            }
            if ($q->status !== 'active') {
                throw new DomainException('materials.quote_state', 409);
            }
            if ($v->version !== $q->current_version) {
                throw new DomainException('materials.quote_outdated', 409);
            }
            if ($v->valid_until->lt(now('Asia/Colombo')->startOfDay())) {
                throw new DomainException('materials.quote_expired', 409);
            }
            SafetyService::guard($actor->id, $q->supplier_actor_id);
            $q->forceFill(['status' => 'accepted'])->save();
            MaterialQuote::query()->where('rfq_id', $r->id)->where('id', '!=', $q->id)->where('status', 'active')->update(['status' => 'declined', 'updated_at' => now()]);
            $r->forceFill(['status' => 'awarded', 'accepted_version_id' => $v->id, 'awarded_at' => now()])->save();
            $o = $this->orderFromQuote($user, $actor, $r, $q, $v);

            return [$r, $o];
        });
        [$r, $o] = $r;
        $this->audit->record('material_rfq.awarded', $user, $r, ['version' => $versionId]);
        $this->audit->record('material.ordered_from_quote', $user, $o, ['rfq' => $r->number, 'version' => $versionId]);
        $this->notifySuppliers($r, 'material_quote_update', ['outcome' => 'decided']);
        $this->notifications->notify($o->supplier_actor_id, 'material_order', ['order_id' => $o->id, 'number' => $o->number, 'title' => mb_substr($o->product_name, 0, 80), 'status' => $o->status]);

        return $r;
    }

    /**
     * The accepted version becomes a confirmed order (IW-101): the supplier already committed to these prices, so there is
     * no second confirmation and no expiry. One line per available quoted item; money copied exactly from the version.
     */
    private function orderFromQuote(User $user, Actor $actor, MaterialRfq $r, MaterialQuote $q, MaterialQuoteVersion $v): MaterialOrder
    {
        $fee = Money::toCents((string) $v->delivery_fee);
        $total = Money::toCents((string) $v->total);
        $goods = $total - $fee;
        if ($goods <= 0) {
            throw new DomainException('materials.quote_state', 409);
        }
        $o = new MaterialOrder;
        $o->forceFill([
            'number' => 'MAT-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)),
            'product_id' => null, 'rfq_id' => $r->id, 'quote_version_id' => $v->id,
            'supplier_actor_id' => $q->supplier_actor_id, 'customer_actor_id' => $actor->id, 'created_by_user_id' => $user->id,
            'product_name' => mb_substr($r->title, 0, 120), 'unit' => 'lot', 'quantity' => '1', 'delivered_qty' => '0',
            'unit_price' => Money::fromCents($goods), 'goods_amount' => Money::fromCents($goods),
            'fulfilment' => $v->fulfilment === 'delivery' ? 'deliver' : 'collect', 'delivery_fee' => Money::fromCents($fee), 'total' => Money::fromCents($total),
            'site_district' => $r->district, 'site_area' => $r->town, 'needed_by' => $r->required_by, 'note' => null,
            'status' => 'confirmed', 'confirmed_at' => now(), 'stock_held' => false, 'expires_at' => null,
        ])->save();
        $items = MaterialRfqItem::query()->where('rfq_id', $r->id)->get()->keyBy('id');
        foreach (MaterialQuoteLine::query()->where('version_id', $v->id)->where('available', true)->get() as $l) {
            $item = $items[$l->rfq_item_id];
            (new MaterialOrderLine)->forceFill(['order_id' => $o->id, 'line_no' => $item->line_no, 'description' => $item->description,
                'offered_spec' => $l->offered_spec, 'alternative' => $l->alternative, 'unit' => $item->unit, 'quantity' => $l->quantity,
                'delivered_qty' => '0', 'unit_price' => $l->unit_price, 'line_total' => $l->line_total])->save();
        }

        return $o;
    }

    // ------------------------------------------------------------------ supplier

    /**
     * Open requests suppliers can quote on (district/town only; never the site access note).
     *
     * @param  array{district?: ?string, category?: ?string}  $f
     * @return Builder<MaterialRfq>
     */
    public function feed(User $user, Actor $actor, array $f): Builder
    {
        $this->supplier($user, $actor, false);
        $q = MaterialRfq::query()->where('status', 'open')->where('closes_at', '>', now())->where('customer_actor_id', '!=', $actor->id)->with('items');
        if (! empty($f['district'])) {
            $q->where('district', $f['district']);
        }
        if (! empty($f['category'])) {
            $code = $f['category'];
            $q->whereHas('items', fn ($i) => $i->whereIn('category_id', Category::query()->where('code', $code)->orWhereHas('parent', fn ($p) => $p->where('code', $code))->select('id')));
        }

        return $q->orderBy('closes_at');
    }

    /** A request as a supplier sees it: open ones, or any it has quoted on. */
    public function forSupplier(User $user, Actor $actor, string $id): MaterialRfq
    {
        $this->supplier($user, $actor, false);
        $r = MaterialRfq::query()->with('items')->find($id) ?? throw new DomainException('not_found', 404);
        $quoted = MaterialQuote::query()->where('rfq_id', $r->id)->where('supplier_actor_id', $actor->id)->exists();
        if ($r->customer_actor_id === $actor->id || (! $quoted && ($r->status !== 'open' || $r->closes_at->lte(now())))) {
            throw new DomainException('not_found', 404);
        }

        return $r;
    }

    /**
     * New quote or a new version of the supplier's quote. Every request line is answered (available or not);
     * totals are worked out here, never taken from the client.
     *
     * @param  array<string, mixed>  $d
     */
    public function submit(User $user, Actor $actor, string $rfqId, array $d): MaterialQuote
    {
        $this->supplier($user, $actor, true);
        $validUntil = Carbon::parse($d['valid_until'], 'Asia/Colombo')->startOfDay();
        $today = now('Asia/Colombo')->startOfDay();
        if ($validUntil->lt($today) || $validUntil->gt($today->copy()->addDays(self::MAX_VALID_DAYS))) {
            throw new DomainException('materials.quote_validity', 422);
        }

        $q = DB::transaction(function () use ($user, $actor, $rfqId, $d) {
            $r = MaterialRfq::query()->with('items')->lockForUpdate()->find($rfqId) ?? throw new DomainException('not_found', 404);
            if ($r->customer_actor_id === $actor->id) {
                throw new DomainException('materials.own_rfq', 409);
            }
            if ($r->status !== 'open' || $r->closes_at->lte(now())) {
                throw new DomainException('materials.rfq_closed', 409);
            }
            SafetyService::guard($actor->id, $r->customer_actor_id);
            if ($r->fulfilment !== 'either' && $d['fulfilment'] !== $r->fulfilment) {
                throw new DomainException('materials.quote_fulfilment', 422);
            }
            $answers = collect($d['lines'])->keyBy('item_id');
            $lines = [];
            $itemsTotal = 0;
            foreach ($r->items as $item) {
                $a = $answers->get($item->id) ?? throw new DomainException('materials.quote_lines', 422);
                if (empty($a['available'])) {
                    $lines[] = ['rfq_item_id' => $item->id, 'available' => false, 'quantity' => null, 'unit_price' => null, 'line_total' => null,
                        'offered_spec' => $this->nullable($a['offered_spec'] ?? null), 'alternative' => false];

                    continue;
                }
                $alternative = (bool) ($a['alternative'] ?? false);
                if ($alternative && ! $r->alternatives_allowed) {
                    throw new DomainException('materials.no_alternatives', 422);
                }
                $qty = Quantity::normal((string) ($a['quantity'] ?? $item->quantity));
                $price = Money::fromCents(Money::toCents((string) $a['unit_price']));
                if (Quantity::toMilli($qty) <= 0 || Money::toCents($price) <= 0) {
                    throw new DomainException('materials.quote_lines', 422);
                }
                $line = Quantity::times($price, $qty);
                $itemsTotal += $line;
                $lines[] = ['rfq_item_id' => $item->id, 'available' => true, 'quantity' => $qty, 'unit_price' => $price, 'line_total' => Money::fromCents($line),
                    'offered_spec' => $this->nullable($a['offered_spec'] ?? null), 'alternative' => $alternative];
            }
            if ($answers->keys()->diff($r->items->pluck('id'))->isNotEmpty()) {
                throw new DomainException('materials.quote_lines', 422);
            }
            if ($itemsTotal <= 0) {
                throw new DomainException('materials.quote_nothing', 422);
            }
            $cents = fn (string $k) => ($d[$k] ?? null) === null || $d[$k] === '' ? 0 : Money::toCents((string) $d[$k]);
            [$delivery, $loading, $discount, $tax] = [$cents('delivery_fee'), $cents('loading_fee'), $cents('discount'), $cents('tax')];
            if ($discount > $itemsTotal) {
                throw new DomainException('materials.quote_discount', 422);
            }

            $q = MaterialQuote::query()->where('rfq_id', $r->id)->where('supplier_actor_id', $actor->id)->lockForUpdate()->first();
            if ($q === null) {
                $q = new MaterialQuote;
                $q->forceFill(['number' => 'MQT-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)), 'rfq_id' => $r->id, 'supplier_actor_id' => $actor->id,
                    'status' => 'active', 'current_version' => 0]);
            } elseif (! in_array($q->status, ['active', 'withdrawn'], true)) {
                throw new DomainException('materials.quote_state', 409);
            }
            $q->forceFill(['status' => 'active', 'current_version' => $q->current_version + 1])->save();
            $v = new MaterialQuoteVersion;
            $v->forceFill([
                'quote_id' => $q->id, 'version' => $q->current_version, 'created_by_user_id' => $user->id, 'valid_until' => $d['valid_until'],
                'items_total' => Money::fromCents($itemsTotal), 'delivery_fee' => Money::fromCents($delivery), 'loading_fee' => Money::fromCents($loading),
                'discount' => Money::fromCents($discount), 'tax' => Money::fromCents($tax), 'tax_note' => $this->nullable($d['tax_note'] ?? null),
                'total' => Money::fromCents($itemsTotal + $delivery + $loading - $discount + $tax), 'fulfilment' => $d['fulfilment'],
                'available_from' => $d['available_from'], 'notes' => $this->nullable($d['notes'] ?? null), 'created_at' => now(),
            ])->save();
            foreach ($lines as $l) {
                (new MaterialQuoteLine)->forceFill($l + ['version_id' => $v->id])->save();
            }

            return $q;
        });
        $this->audit->record('material_quote.version', $user, $q, ['version' => $q->current_version]);
        $r = MaterialRfq::query()->find($q->rfq_id);
        $this->notifications->notify($r->customer_actor_id, 'material_quote', ['rfq_id' => $r->id, 'quote_id' => $q->id, 'number' => $r->number, 'title' => $r->title], 'mq:'.$q->id.':'.$q->current_version);

        return $q->load('versions.lines');
    }

    public function withdraw(User $user, Actor $actor, string $quoteId): MaterialQuote
    {
        $this->supplier($user, $actor, false);
        $q = DB::transaction(function () use ($actor, $quoteId) {
            $q = MaterialQuote::query()->where('supplier_actor_id', $actor->id)->lockForUpdate()->find($quoteId) ?? throw new DomainException('not_found', 404);
            if ($q->status !== 'active') {
                throw new DomainException('materials.quote_state', 409);
            }
            $q->forceFill(['status' => 'withdrawn'])->save();

            return $q;
        });
        $this->audit->record('material_quote.withdrawn', $user, $q, []);

        return $q;
    }

    /** @return Collection<int, MaterialQuote> */
    public function myQuotes(User $user, Actor $actor): Collection
    {
        $this->supplier($user, $actor, false);

        return MaterialQuote::query()->where('supplier_actor_id', $actor->id)->with(['rfq', 'versions'])->latest('updated_at')->limit(100)->get();
    }

    // ------------------------------------------------------------------ both sides

    /** @return array{0: MaterialQuote, 1: string} quote and side (customer|supplier) */
    public function quote(User $user, Actor $actor, string $quoteId): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $q = MaterialQuote::query()->with(['rfq.items', 'versions.lines'])->find($quoteId) ?? throw new DomainException('not_found', 404);
        $side = match ($actor->id) {
            $q->supplier_actor_id => 'supplier',
            $q->rfq->customer_actor_id => 'customer',
            default => throw new DomainException('not_found', 404),
        };
        if ($side === 'customer' && $q->status === 'withdrawn') {
            throw new DomainException('not_found', 404);
        }

        return [$q, $side];
    }

    /** @return Collection<int, MaterialQuoteMessage> */
    public function messages(User $user, Actor $actor, string $quoteId): Collection
    {
        [$q] = $this->quote($user, $actor, $quoteId);
        MaterialQuoteMessage::query()->where('quote_id', $q->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

        return MaterialQuoteMessage::query()->where('quote_id', $q->id)->orderBy('created_at')->limit(500)->get();
    }

    public function send(User $user, Actor $actor, string $quoteId, string $body): MaterialQuoteMessage
    {
        [$q, $side] = $this->quote($user, $actor, $quoteId);
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity);
        if ($q->status === 'withdrawn' || $q->rfq->status === 'cancelled' || ($q->status === 'declined' && $q->updated_at->lt(now()->subDays(30)))) {
            throw new DomainException('messages.closed', 409);
        }
        $other = $side === 'customer' ? $q->supplier_actor_id : $q->rfq->customer_actor_id;
        SafetyService::guard($actor->id, $other);
        $m = new MaterialQuoteMessage;
        $m->forceFill(['quote_id' => $q->id, 'sender_actor_id' => $actor->id, 'sender_user_id' => $user->id, 'body' => trim($body), 'created_at' => now()])->save();
        $this->notifications->notify($other, 'material_quote_message', ['quote_id' => $q->id, 'number' => $q->rfq->number, 'title' => $q->rfq->title], 'mqm:'.$q->id);

        return $m;
    }

    /** Hourly: requests past their closing time stop taking quotes. */
    public function closeDue(): int
    {
        return MaterialRfq::query()->where('status', 'open')->where('closes_at', '<=', now())->update(['status' => 'closed', 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ helpers

    private function notifyMatchingSuppliers(MaterialRfq $r): void
    {
        $categoryIds = $r->items->pluck('category_id')->unique()->values();
        $suppliers = MaterialProduct::query()->where('published', true)->whereNull('hidden_at')->where('district', $r->district)
            ->whereIn('category_id', $categoryIds)->where('actor_id', '!=', $r->customer_actor_id)
            ->whereIn('actor_id', ActorRole::query()->where('role', Role::MaterialSupplier->value)->where('status', ActorRole::STATUS_ACTIVE)->select('actor_id'))
            ->distinct()->limit(200)->pluck('actor_id')->all();
        if ($suppliers !== []) {
            $this->notifications->notifyMany($suppliers, 'material_rfq', ['rfq_id' => $r->id, 'number' => $r->number, 'title' => $r->title]);
        }
    }

    /** @param array<string, mixed> $extra */
    private function notifySuppliers(MaterialRfq $r, string $kind, array $extra): void
    {
        $quotes = MaterialQuote::query()->where('rfq_id', $r->id)->where('status', '!=', 'withdrawn')->get(['id', 'supplier_actor_id', 'status']);
        foreach ($quotes as $q) {
            $this->notifications->notify($q->supplier_actor_id, $kind, $extra + ['quote_id' => $q->id, 'status' => $q->status, 'number' => $r->number, 'title' => $r->title], 'mqu:'.$q->id.':'.$q->status);
        }
    }

    private function supplier(User $user, Actor $actor, bool $needsVerified): void
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, $needsVerified);
        $role = $actor->roles()->where('role', Role::MaterialSupplier->value)->first();
        if ($role === null || ! in_array($role->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true)) {
            throw new DomainException('materials.not_supplier', 403);
        }
        if ($needsVerified && $role->status !== ActorRole::STATUS_ACTIVE) {
            throw new DomainException('materials.not_verified', 403);
        }
    }

    private function nullable(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
