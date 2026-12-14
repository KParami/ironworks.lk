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
use App\Domain\Materials\Models\MaterialDelivery;
use App\Domain\Materials\Models\MaterialIssue;
use App\Domain\Materials\Models\MaterialMessage;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialOrderLine;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Models\MaterialStockMove;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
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
 * Building materials, part 1 (IW-093, FR-MAT-01…08).
 *  Supplier: products (fixed price or quote-only), stock with a movement ledger (stock never below zero).
 *  Customer: direct order of a fixed-price product — the quantity is reserved atomically when the order is placed and
 *  released if the supplier declines, the order expires or is cancelled. Delivered quantity can never exceed the order.
 *  Receipt is confirmed by the customer; wrong/damaged/missing goods are reported and answered.
 *  Payment for goods is between customer and supplier — the platform never holds it.
 */
class MaterialService
{
    public const ATTRIBUTES = ['size', 'thickness', 'grade', 'colour', 'length', 'weight', 'standard'];

    public const OPEN = ['placed', 'confirmed', 'preparing', 'ready', 'dispatched'];

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
    ) {}

    // ------------------------------------------------------------------ public

    public function listed(): Builder
    {
        return MaterialProduct::query()->where('published', true)->whereNull('hidden_at')
            ->whereHas('actor', fn ($a) => $a->where('status', Actor::STATUS_ACTIVE)
                ->whereHas('roles', fn ($r) => $r->where('role', Role::MaterialSupplier->value)->where('status', ActorRole::STATUS_ACTIVE)));
    }

    /** @param array{category?: ?string, district?: ?string, q?: ?string, in_stock?: ?bool} $f */
    public function search(array $f): Builder
    {
        $query = $this->listed()->with('category');
        if (($f['category'] ?? null) !== null) {
            $code = $f['category'];
            $query->whereHas('category', fn ($c) => $c->where('code', $code)->orWhereHas('parent', fn ($p) => $p->where('code', $code)));
        }
        if (($f['district'] ?? null) !== null) {
            $query->where('district', $f['district']);
        }
        if ($f['in_stock'] ?? false) {
            $query->whereColumn('stock', '>=', 'min_order');
        }
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 60)).'%';
            $query->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('brand', 'ilike', $like));
        }

        return $query->orderByDesc('updated_at');
    }

    public function publicProduct(string $id): MaterialProduct
    {
        return $this->listed()->with('category')->find($id) ?? throw new DomainException('not_found', 404);
    }

    /**
     * Up to four listed products side by side (IW-102, FR-MAT-04), in the order asked; hidden, unpublished or unknown ids
     * are left out silently. Also returns, per supplier, the number of completed orders — a fact, never a paid badge.
     *
     * @param  list<string>  $ids
     * @return array{0: list<MaterialProduct>, 1: array<string, int>}
     */
    public function compare(array $ids): array
    {
        $ids = array_values(array_unique(array_slice($ids, 0, 4)));
        $found = $this->listed()->with('category')->whereIn('id', $ids)->get()->keyBy('id');
        $items = array_values(array_filter(array_map(fn (string $id) => $found->get($id), $ids)));
        $completed = MaterialOrder::query()->where('status', 'completed')->whereIn('supplier_actor_id', array_map(fn ($p) => $p->actor_id, $items))
            ->groupBy('supplier_actor_id')->selectRaw('supplier_actor_id, count(*) as n')->pluck('n', 'supplier_actor_id')->map(fn ($n) => (int) $n)->all();

        return [$items, $completed];
    }

    // ------------------------------------------------------------------ supplier: products and stock

    /** @param array<string, mixed> $data */
    public function saveProduct(User $user, Actor $actor, ?string $id, array $data): MaterialProduct
    {
        $this->supplier($user, $actor, OrgAbility::EditProfile, false);
        $category = Category::query()->where('code', $data['category'])->where('level', 'leaf')->where('enabled', true)->where('module', 'materials')->first()
            ?? throw new DomainException('materials.invalid_category', 422);
        if (! isset(SriLankaGeo::DISTRICTS[$data['district']])) {
            throw new DomainException('materials.invalid_district', 422);
        }
        $pricing = $data['pricing'] ?? 'fixed';
        if ($pricing === 'fixed' && (($data['price'] ?? null) === null || Money::toCents((string) $data['price']) <= 0)) {
            throw new DomainException('materials.price_required', 422);
        }
        $collect = (bool) ($data['collect'] ?? true);
        $fee = ($data['delivery_fee'] ?? null) === null || $data['delivery_fee'] === '' ? null : Money::fromCents(Money::toCents((string) $data['delivery_fee']));
        if (! $collect && $fee === null) {
            throw new DomainException('materials.no_fulfilment', 422);
        }
        $attrs = [];
        foreach (self::ATTRIBUTES as $k) {
            $v = trim((string) ($data['attributes'][$k] ?? ''));
            if ($v !== '') {
                $attrs[$k] = mb_substr($v, 0, 60);
            }
        }
        $p = $id === null ? new MaterialProduct : $this->ownProduct($actor, $id);
        $p->forceFill([
            'actor_id' => $actor->id, 'category_id' => $category->id, 'name' => trim((string) $data['name']), 'description' => trim((string) $data['description']),
            'source_locale' => $data['source_locale'] ?? app()->getLocale(), 'brand' => $this->nullable($data['brand'] ?? null), 'sku' => $this->nullable($data['sku'] ?? null),
            'attributes' => $attrs, 'unit' => $data['unit'], 'pricing' => $pricing,
            'price' => $pricing === 'fixed' ? Money::fromCents(Money::toCents((string) $data['price'])) : null,
            'min_order' => Quantity::normal((string) ($data['min_order'] ?? '1')),
            'low_stock_at' => ($data['low_stock_at'] ?? null) === null || $data['low_stock_at'] === '' ? null : Quantity::normal((string) $data['low_stock_at']),
            'district' => $data['district'], 'area' => $this->nullable($data['area'] ?? null),
            'collect' => $collect, 'delivery_fee' => $fee, 'delivery_note' => $this->nullable($data['delivery_note'] ?? null),
        ] + ($id === null ? ['published' => false, 'stock' => '0'] : []))->save();
        $this->audit->record($id === null ? 'material_product.created' : 'material_product.updated', $user, $p, ['category' => $category->code]);

        return $p->refresh()->load('category');
    }

    public function publish(User $user, Actor $actor, string $id, bool $on): MaterialProduct
    {
        $this->supplier($user, $actor, OrgAbility::EditProfile, $on);
        $p = $this->ownProduct($actor, $id);
        $p->forceFill(['published' => $on])->save();
        $this->audit->record($on ? 'material_product.published' : 'material_product.unpublished', $user, $p, []);

        return $p->load('category');
    }

    /** @return Collection<int, MaterialProduct> */
    public function myProducts(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return MaterialProduct::query()->with('category')->where('actor_id', $actor->id)->latest()->limit(500)->get();
    }

    public function myProduct(User $user, Actor $actor, string $id): MaterialProduct
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return $this->ownProduct($actor, $id)->load('category');
    }

    /** Stock in or out with a reason (FR-MAT-03). Returns the ledger row. */
    public function adjustStock(User $user, Actor $actor, string $id, string $change, string $reason, ?string $note): MaterialStockMove
    {
        $this->supplier($user, $actor, OrgAbility::UpdateDeliveries, false);
        $milli = Quantity::toMilli($change);
        if ($milli === 0 || ! in_array($reason, ['restock', 'adjust', 'return', 'damaged', 'count'], true)) {
            throw new DomainException('materials.invalid_quantity', 422);
        }

        return DB::transaction(function () use ($user, $actor, $id, $milli, $reason, $note) {
            $p = $this->ownProduct($actor, $id);

            return $this->move($p->id, null, $milli, $reason, $note, $user, 'materials.stock_negative');
        });
    }

    /** @return Collection<int, MaterialStockMove> */
    public function stockLedger(User $user, Actor $actor, string $id): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return MaterialStockMove::query()->where('product_id', $this->ownProduct($actor, $id)->id)->latest('created_at')->limit(300)->get();
    }

    // ------------------------------------------------------------------ customer

    /** @param array<string, mixed> $data */
    public function order(User $user, Actor $actor, string $productId, array $data): MaterialOrder
    {
        $this->access->authorize($user, $actor, OrgAbility::PostRequests);
        $p = $this->publicProduct($productId);
        if ($p->actor_id === $actor->id) {
            throw new DomainException('materials.own_product', 409);
        }
        SafetyService::guard($actor->id, $p->actor_id);
        if ($p->pricing !== 'fixed') {
            throw new DomainException('materials.quote_only', 409);
        }
        if (! isset(SriLankaGeo::DISTRICTS[$data['site_district']])) {
            throw new DomainException('materials.invalid_district', 422);
        }
        $fulfilment = $data['fulfilment'];
        if (($fulfilment === 'deliver' && $p->delivery_fee === null) || ($fulfilment === 'collect' && ! $p->collect)) {
            throw new DomainException('materials.fulfilment_unavailable', 422);
        }
        $qty = Quantity::toMilli((string) $data['quantity']);
        if ($qty <= 0 || $qty < Quantity::toMilli((string) $p->min_order)) {
            throw new DomainException('materials.below_minimum', 422);
        }
        if (($data['needed_by'] ?? null) !== null && Carbon::parse($data['needed_by'], 'Asia/Colombo')->lt(today('Asia/Colombo'))) {
            throw new DomainException('materials.invalid_date', 422);
        }
        $goods = Quantity::times((string) $p->price, Quantity::fromMilli($qty));
        $fee = $fulfilment === 'deliver' ? Money::toCents((string) $p->delivery_fee) : 0;

        return DB::transaction(function () use ($user, $actor, $p, $data, $qty, $goods, $fee, $fulfilment) {
            Actor::query()->whereKey($actor->id)->lockForUpdate()->first();
            if (MaterialOrder::query()->where('customer_actor_id', $actor->id)->where('status', 'placed')->count() >= (int) $this->setting('materials.max_open_orders')) {
                throw new DomainException('materials.too_many_open', 409);
            }
            $o = new MaterialOrder;
            $o->forceFill([
                'number' => 'MAT-'.now('Asia/Colombo')->format('y').'-'.strtoupper(Str::random(6)),
                'product_id' => $p->id, 'supplier_actor_id' => $p->actor_id, 'customer_actor_id' => $actor->id, 'created_by_user_id' => $user->id,
                'product_name' => $p->name, 'unit' => $p->unit, 'quantity' => Quantity::fromMilli($qty), 'delivered_qty' => '0',
                'unit_price' => $p->price, 'goods_amount' => Money::fromCents($goods), 'fulfilment' => $fulfilment,
                'delivery_fee' => Money::fromCents($fee), 'total' => Money::fromCents($goods + $fee),
                'site_district' => $data['site_district'], 'site_area' => $this->nullable($data['site_area'] ?? null),
                'needed_by' => $data['needed_by'] ?? null, 'note' => $this->nullable($data['note'] ?? null),
                'status' => 'placed', 'stock_held' => true, 'expires_at' => now()->addHours((int) $this->setting('materials.response_hours')),
            ])->save();
            // Reserve atomically: the UPDATE only succeeds while enough stock remains, so two orders can never oversell.
            $this->move($p->id, $o->id, -$qty, 'reserve', null, $user, 'materials.out_of_stock');
            $this->audit->record('material.ordered', $user, $o, ['product' => $p->id, 'quantity' => $o->quantity]);
            $this->notifications->notify($p->actor_id, 'material_order', $this->label($o));

            return $o;
        });
    }

    public function cancel(User $user, Actor $actor, string $id, ?string $reason): MaterialOrder
    {
        return DB::transaction(function () use ($user, $actor, $id, $reason) {
            $o = $this->locked($id, participant: $actor);
            $side = $o->customer_actor_id === $actor->id ? 'customer' : 'supplier';
            $this->access->authorize($user, $actor, $side === 'customer' ? OrgAbility::PostRequests : OrgAbility::SubmitQuotes);
            $allowed = $side === 'customer' ? ['placed', 'confirmed'] : ['confirmed', 'preparing', 'ready'];
            if (! in_array($o->status, $allowed, true)) {
                throw new DomainException('materials.not_cancellable', 409);
            }
            if ($side === 'supplier' && trim((string) $reason) === '') {
                throw new DomainException('materials.reason_required', 422);
            }
            $this->release($o, $user);
            $o->forceFill(['status' => 'cancelled', 'cancelled_by' => $side, 'reason' => $this->nullable($reason), 'expires_at' => null])->save();
            $this->audit->record('material.cancelled', $user, $o, ['by' => $side]);
            $this->notifications->notify($side === 'customer' ? $o->supplier_actor_id : $o->customer_actor_id, 'material_update', $this->label($o));

            return $o;
        });
    }

    /** Goods arrived as expected: the order is completed (FR-MAT-08). */
    public function confirmReceived(User $user, Actor $actor, string $id): MaterialOrder
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $id) {
            $o = $this->locked($id, customer: $actor);
            $openIssues = MaterialIssue::query()->where('order_id', $o->id)->where('status', 'open')->exists();
            if (! in_array($o->status, ['delivered', 'disputed'], true) || $openIssues) {
                throw new DomainException('materials.not_delivered', 409);
            }
            MaterialDelivery::query()->where('order_id', $o->id)->whereNull('customer_ack_at')->update(['customer_ack_at' => now(), 'updated_at' => now()]);
            $o->forceFill(['status' => 'completed', 'received_at' => now(), 'completed_at' => now()])->save();
            $this->audit->record('material.completed', $user, $o, []);
            $this->notifications->notify($o->supplier_actor_id, 'material_update', $this->label($o));

            return $o;
        });
    }

    /** @param array{kind: string, quantity?: ?string, description: string, wants: string, line_id?: ?string} $data */
    public function reportIssue(User $user, Actor $actor, string $id, array $data): MaterialIssue
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $id, $data) {
            $o = $this->locked($id, customer: $actor);
            // Quote orders: the issue may name one line, and "something arrived" means any line has deliveries.
            $line = $this->line($o, $data['line_id'] ?? null);
            $delivered = $o->fromQuote()
                ? MaterialOrderLine::query()->where('order_id', $o->id)->where('delivered_qty', '>', 0)->exists()
                : Quantity::toMilli((string) $o->delivered_qty) > 0;
            $shipped = in_array($o->status, ['dispatched', 'delivered', 'disputed'], true);
            $ok = $o->fromQuote()
                ? in_array($o->status, ['confirmed', 'preparing', 'ready', 'dispatched', 'delivered', 'disputed'], true) && ($delivered || ($data['kind'] === 'missing' && $shipped))
                : $shipped && ($delivered || $data['kind'] === 'missing');
            if (! $ok) {
                throw new DomainException('materials.not_delivered', 409);
            }
            if (MaterialIssue::query()->where('order_id', $o->id)->count() >= 10) {
                throw new DomainException('materials.too_many_issues', 409);
            }
            $qty = ($data['quantity'] ?? null) === null || $data['quantity'] === '' ? null : Quantity::toMilli((string) $data['quantity']);
            $limit = $line !== null ? (string) $line->quantity : ($o->fromQuote() ? null : (string) $o->quantity);
            if ($qty !== null && ($qty <= 0 || $limit === null || $qty > Quantity::toMilli($limit))) {
                throw new DomainException('materials.invalid_quantity', 422);
            }
            $i = new MaterialIssue;
            $i->forceFill(['order_id' => $o->id, 'order_line_id' => $line?->id, 'kind' => $data['kind'], 'quantity' => $qty === null ? null : Quantity::fromMilli($qty),
                'description' => trim($data['description']), 'wants' => $data['wants'], 'status' => 'open'])->save();
            $o->forceFill(['status' => 'disputed'])->save();
            $this->audit->record('material.issue_reported', $user, $i, ['order' => $o->number, 'kind' => $i->kind]);
            $this->notifications->notify($o->supplier_actor_id, 'material_update', $this->label($o));

            return $i;
        });
    }

    // ------------------------------------------------------------------ supplier: order handling

    public function confirm(User $user, Actor $actor, string $id): MaterialOrder
    {
        $this->supplier($user, $actor, OrgAbility::SubmitQuotes, true);

        return $this->step($user, $actor, $id, ['placed'], 'confirmed', ['confirmed_at' => now(), 'expires_at' => null], 'material.confirmed', function (MaterialOrder $o) {
            if ($o->expires_at !== null && $o->expires_at->isPast()) {
                throw new DomainException('materials.expired', 409);
            }
        });
    }

    public function decline(User $user, Actor $actor, string $id, ?string $reason): MaterialOrder
    {
        $this->supplier($user, $actor, OrgAbility::SubmitQuotes, false);

        return DB::transaction(function () use ($user, $actor, $id, $reason) {
            $o = $this->locked($id, supplier: $actor);
            if ($o->status !== 'placed') {
                throw new DomainException('materials.wrong_state', 409);
            }
            $this->release($o, $user);
            $o->forceFill(['status' => 'declined', 'reason' => $this->nullable($reason), 'expires_at' => null])->save();
            $this->audit->record('material.declined', $user, $o, []);
            $this->notifications->notify($o->customer_actor_id, 'material_update', $this->label($o));

            return $o;
        });
    }

    /** confirmed → preparing → ready → dispatched (dispatch only for delivery orders). */
    public function advance(User $user, Actor $actor, string $id, string $to): MaterialOrder
    {
        $this->supplier($user, $actor, OrgAbility::UpdateDeliveries, false);
        $from = ['preparing' => ['confirmed'], 'ready' => ['confirmed', 'preparing'], 'dispatched' => ['confirmed', 'preparing', 'ready']][$to]
            ?? throw new DomainException('not_found', 404);

        return $this->step($user, $actor, $id, $from, $to, $to === 'dispatched' ? ['dispatched_at' => now()] : [], 'material.'.$to, function (MaterialOrder $o) use ($to) {
            if ($to === 'dispatched' && $o->fulfilment !== 'deliver') {
                throw new DomainException('materials.wrong_state', 409);
            }
        });
    }

    /** Record goods handed over or delivered (partial allowed). Never more than ordered (also a DB CHECK). */
    public function recordDelivery(User $user, Actor $actor, string $id, string $quantity, ?string $vehicle, ?string $note, ?string $lineId = null): MaterialDelivery
    {
        $this->supplier($user, $actor, OrgAbility::UpdateDeliveries, false);

        return DB::transaction(function () use ($user, $actor, $id, $quantity, $vehicle, $note, $lineId) {
            $o = $this->locked($id, supplier: $actor);
            if (! in_array($o->status, ['confirmed', 'preparing', 'ready', 'dispatched', 'disputed'], true)) {
                throw new DomainException('materials.wrong_state', 409);
            }
            if ($o->fromQuote()) {
                return $this->deliverLine($user, $o, $lineId, $quantity, $vehicle, $note);
            }
            if ($lineId !== null) {
                throw new DomainException('materials.invalid_line', 422);
            }
            $q = Quantity::toMilli($quantity);
            $done = Quantity::toMilli((string) $o->delivered_qty) + $q;
            if ($q <= 0 || $done > Quantity::toMilli((string) $o->quantity)) {
                throw new DomainException('materials.over_delivery', 422);
            }
            $d = new MaterialDelivery;
            $d->forceFill(['order_id' => $o->id, 'quantity' => Quantity::fromMilli($q), 'vehicle' => $this->nullable($vehicle), 'note' => $this->nullable($note),
                'recorded_by_user_id' => $user->id])->save();
            $complete = $done === Quantity::toMilli((string) $o->quantity);
            $o->forceFill(['delivered_qty' => Quantity::fromMilli($done)] + ($complete && $o->status !== 'disputed' ? ['status' => 'delivered'] : []))->save();
            $this->audit->record('material.delivered', $user, $o, ['quantity' => $d->quantity, 'total_delivered' => $o->delivered_qty]);
            $this->notifications->notify($o->customer_actor_id, 'material_update', $this->label($o));

            return $d;
        });
    }

    public function answerIssue(User $user, Actor $actor, string $issueId, bool $agree, ?string $note): MaterialIssue
    {
        $this->supplier($user, $actor, OrgAbility::SubmitQuotes, false);

        return DB::transaction(function () use ($user, $actor, $issueId, $agree, $note) {
            $i = MaterialIssue::query()->lockForUpdate()->find($issueId) ?? throw new DomainException('not_found', 404);
            $o = $this->locked($i->order_id, supplier: $actor);
            if ($i->status !== 'open') {
                throw new DomainException('materials.issue_answered', 409);
            }
            if (! $agree && trim((string) $note) === '') {
                throw new DomainException('materials.reason_required', 422);
            }
            $i->forceFill(['status' => $agree ? 'agreed' : 'rejected', 'supplier_note' => $this->nullable($note)])->save();
            $this->audit->record($agree ? 'material.issue_agreed' : 'material.issue_rejected', $user, $i, ['order' => $o->number]);
            $this->notifications->notify($o->customer_actor_id, 'material_update', $this->label($o));

            return $i;
        });
    }

    // ------------------------------------------------------------------ both sides

    /** @return Collection<int, MaterialOrder> */
    public function orders(User $user, Actor $actor, string $side): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return MaterialOrder::query()->where($side === 'supplier' ? 'supplier_actor_id' : 'customer_actor_id', $actor->id)->latest()->limit(200)->get();
    }

    public function orderFor(User $user, Actor $actor, string $id): MaterialOrder
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        $o = MaterialOrder::query()->with(['deliveries', 'issues', 'lines'])->find($id);
        if ($o === null || ! in_array($actor->id, [$o->customer_actor_id, $o->supplier_actor_id], true)) {
            throw new DomainException('not_found', 404);
        }

        return $o;
    }

    /** @return Collection<int, MaterialMessage> */
    public function messages(User $user, Actor $actor, string $id): Collection
    {
        $o = $this->orderFor($user, $actor, $id);
        MaterialMessage::query()->where('order_id', $o->id)->where('sender_actor_id', '!=', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

        return MaterialMessage::query()->where('order_id', $o->id)->orderBy('created_at')->limit(500)->get();
    }

    public function send(User $user, Actor $actor, string $id, string $body): MaterialMessage
    {
        $o = $this->orderFor($user, $actor, $id);
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity);
        if (in_array($o->status, ['declined', 'cancelled', 'expired', 'completed'], true) && $o->updated_at->lt(now()->subDays(30))) {
            throw new DomainException('messages.closed', 409);
        }
        SafetyService::guard($actor->id, $actor->id === $o->supplier_actor_id ? $o->customer_actor_id : $o->supplier_actor_id);
        $m = new MaterialMessage;
        $m->forceFill(['order_id' => $o->id, 'sender_actor_id' => $actor->id, 'sender_user_id' => $user->id, 'body' => trim($body)])->save();
        $this->notifications->notify($actor->id === $o->supplier_actor_id ? $o->customer_actor_id : $o->supplier_actor_id, 'material_message', $this->label($o), 'm:'.$o->id);

        return $m;
    }

    // ------------------------------------------------------------------ staff and housekeeping

    public function hideProduct(StaffUser $staff, string $id, ?string $reason): MaterialProduct
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $p = MaterialProduct::query()->find($id) ?? throw new DomainException('not_found', 404);
        $hide = $reason !== null && trim($reason) !== '';
        $p->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_reason' => $hide ? trim($reason) : null])->save();
        $this->audit->record($hide ? 'material_product.hidden' : 'material_product.unhidden', $staff, $p, []);

        return $p;
    }

    /** Orders the supplier did not confirm in time expire and give their stock back. */
    public function expire(): int
    {
        $n = 0;
        foreach (MaterialOrder::query()->where('status', 'placed')->where('expires_at', '<=', now())->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$n) {
                $o = MaterialOrder::query()->lockForUpdate()->find($id);
                if ($o?->status === 'placed') {
                    $this->release($o, null);
                    $o->forceFill(['status' => 'expired', 'expires_at' => null])->save();
                    $this->notifications->notify($o->customer_actor_id, 'material_update', $this->label($o));
                    $n++;
                }
            });
        }

        return $n;
    }

    // ------------------------------------------------------------------ internals

    private function supplier(User $user, Actor $actor, OrgAbility $ability, bool $needsVerified): void
    {
        $this->access->authorize($user, $actor, $ability);
        $role = $actor->roles()->where('role', Role::MaterialSupplier->value)->first();
        if ($role === null || ! in_array($role->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true)) {
            throw new DomainException('materials.not_supplier', 403);
        }
        if ($needsVerified && $role->status !== ActorRole::STATUS_ACTIVE) {
            throw new DomainException('materials.not_verified', 403);
        }
    }

    private function ownProduct(Actor $actor, string $id): MaterialProduct
    {
        return MaterialProduct::query()->where('actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }

    private function locked(string $id, ?Actor $customer = null, ?Actor $supplier = null, ?Actor $participant = null): MaterialOrder
    {
        $o = MaterialOrder::query()->lockForUpdate()->find($id);
        $ok = $o !== null && match (true) {
            $customer !== null => $o->customer_actor_id === $customer->id,
            $supplier !== null => $o->supplier_actor_id === $supplier->id,
            default => in_array($participant?->id, [$o->customer_actor_id, $o->supplier_actor_id], true),
        };

        return $ok ? $o : throw new DomainException('not_found', 404);
    }

    /** @param list<string> $from */
    private function step(User $user, Actor $actor, string $id, array $from, string $to, array $extra, string $event, ?callable $check = null): MaterialOrder
    {
        return DB::transaction(function () use ($user, $actor, $id, $from, $to, $extra, $event, $check) {
            $o = $this->locked($id, supplier: $actor);
            if (! in_array($o->status, $from, true)) {
                throw new DomainException('materials.wrong_state', 409);
            }
            if ($check !== null) {
                $check($o);
            }
            $o->forceFill(['status' => $to] + $extra)->save();
            $this->audit->record($event, $user, $o, []);
            $this->notifications->notify($o->customer_actor_id, 'material_update', $this->label($o));

            return $o;
        });
    }

    /**
     * Atomic stock change + ledger row. The conditional UPDATE never lets stock go below zero (also a DB CHECK).
     */
    private function move(string $productId, ?string $orderId, int $milli, string $reason, ?string $note, ?User $user, string $error): MaterialStockMove
    {
        $qty = Quantity::fromMilli(abs($milli));
        $row = $milli < 0
            ? DB::selectOne('UPDATE material_products SET stock = stock - ?::numeric, updated_at = now() WHERE id = ? AND stock >= ?::numeric RETURNING stock', [$qty, $productId, $qty])
            : DB::selectOne('UPDATE material_products SET stock = stock + ?::numeric, updated_at = now() WHERE id = ? RETURNING stock', [$qty, $productId]);
        if ($row === null) {
            throw new DomainException($error, 409);
        }
        $m = new MaterialStockMove;
        $m->forceFill(['product_id' => $productId, 'order_id' => $orderId, 'change' => Quantity::fromMilli($milli), 'balance' => Quantity::normal((string) $row->stock),
            'reason' => $reason, 'note' => $note === null ? null : mb_substr(trim($note), 0, 300), 'user_id' => $user?->id, 'created_at' => now()])->save();

        return $m;
    }

    /** Give back the part of the order not yet handed over. */
    private function release(MaterialOrder $o, ?User $user): void
    {
        if (! $o->stock_held) {
            return;
        }
        $left = Quantity::toMilli((string) $o->quantity) - Quantity::toMilli((string) $o->delivered_qty);
        if ($left > 0) {
            $this->move($o->product_id, $o->id, $left, 'release', null, $user, 'materials.stock_negative');
        }
        $o->stock_held = false;
    }

    /** Delivery of one line of a quote order; the order is delivered once every line is complete. */
    private function deliverLine(User $user, MaterialOrder $o, ?string $lineId, string $quantity, ?string $vehicle, ?string $note): MaterialDelivery
    {
        $line = $this->line($o, $lineId) ?? throw new DomainException('materials.invalid_line', 422);
        $line = MaterialOrderLine::query()->lockForUpdate()->find($line->id);
        $q = Quantity::toMilli($quantity);
        $done = Quantity::toMilli((string) $line->delivered_qty) + $q;
        if ($q <= 0 || $done > Quantity::toMilli((string) $line->quantity)) {
            throw new DomainException('materials.over_delivery', 422);
        }
        $line->forceFill(['delivered_qty' => Quantity::fromMilli($done)])->save();
        $d = new MaterialDelivery;
        $d->forceFill(['order_id' => $o->id, 'order_line_id' => $line->id, 'quantity' => Quantity::fromMilli($q), 'vehicle' => $this->nullable($vehicle),
            'note' => $this->nullable($note), 'recorded_by_user_id' => $user->id])->save();
        $complete = ! MaterialOrderLine::query()->where('order_id', $o->id)->whereColumn('delivered_qty', '<', 'quantity')->exists();
        if ($complete) {
            $o->forceFill(['delivered_qty' => $o->quantity] + ($o->status !== 'disputed' ? ['status' => 'delivered'] : []))->save();
        }
        $this->audit->record('material.delivered', $user, $o, ['line' => $line->line_no, 'quantity' => $d->quantity, 'line_delivered' => $line->delivered_qty]);
        $this->notifications->notify($o->customer_actor_id, 'material_update', $this->label($o));

        return $d;
    }

    /** A line of this quote order, or null when none is named; a line of another order or of a product order is refused. */
    private function line(MaterialOrder $o, ?string $lineId): ?MaterialOrderLine
    {
        if ($lineId === null || $lineId === '') {
            return null;
        }
        if (! $o->fromQuote()) {
            throw new DomainException('materials.invalid_line', 422);
        }

        return MaterialOrderLine::query()->where('order_id', $o->id)->find($lineId) ?? throw new DomainException('materials.invalid_line', 422);
    }

    /** @return array<string, string> */
    private function label(MaterialOrder $o): array
    {
        return ['order_id' => $o->id, 'number' => $o->number, 'title' => mb_substr($o->product_name, 0, 80), 'status' => $o->status];
    }

    private function setting(string $key): mixed
    {
        return $this->config->effectiveValues()[$key];
    }

    private function nullable(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
