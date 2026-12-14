<?php

namespace App\Domain\Materials\Services;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Materials\Models\MaterialDelivery;
use App\Domain\Materials\Models\MaterialIssue;
use App\Domain\Materials\Models\MaterialMessage;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialOrderLine;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Models\MaterialQuoteVersion;
use App\Domain\Materials\Models\MaterialRfq;
use App\Domain\Materials\Models\MaterialStockMove;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Verification\Services\VerificationService;
use App\Support\Quantity;

/** Public product fields; the owner also sees exact stock and low-stock level. Never phone or exact address. */
class MaterialPresenter
{
    private function district(string $code, string $locale): array
    {
        return ['code' => $code, 'name' => SriLankaGeo::DISTRICTS[$code][$locale] ?? $code];
    }

    /** @return array<string, mixed> */
    public function product(MaterialProduct $p, string $locale, bool $owner = false): array
    {
        $stock = Quantity::toMilli((string) $p->stock);
        $min = Quantity::toMilli((string) $p->min_order);
        $out = [
            'id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'source_locale' => $p->source_locale,
            'category' => ['code' => $p->category->code, 'title' => $p->category->label($locale)],
            'brand' => $p->brand, 'sku' => $p->sku, 'attributes' => (object) ($p->attributes ?? []), 'unit' => $p->unit,
            'pricing' => $p->pricing, 'price' => $p->price, 'min_order' => Quantity::normal((string) $p->min_order),
            'stock_status' => $p->pricing === 'quote' ? 'ask' : ($stock >= $min ? (($p->low_stock_at !== null && $stock <= Quantity::toMilli((string) $p->low_stock_at)) ? 'low' : 'in_stock') : 'out'),
            // How much can be ordered right now (fixed-price products).
            'available' => $p->pricing === 'fixed' ? Quantity::fromMilli($stock) : null,
            'district' => $this->district($p->district, $locale), 'area' => $p->area,
            'collect' => $p->collect, 'delivery_fee' => $p->delivery_fee, 'delivery_note' => $p->delivery_note,
            'supplier' => ['actor_id' => $p->actor_id, 'name' => RentalPresenter::providerName($p->actor_id),
                'verification' => VerificationService::publicScope($p->actor_id, Role::MaterialSupplier->value)],
        ];
        if ($owner) {
            $out += ['stock' => Quantity::normal((string) $p->stock), 'low_stock_at' => $p->low_stock_at === null ? null : Quantity::normal((string) $p->low_stock_at),
                'published' => $p->published, 'hidden_reason' => $p->hidden_reason];
        }

        return $out;
    }

    /**
     * A product for the compare view: the public fields plus the supplier's completed orders count.
     *
     * @param  array<string, int>  $completed
     * @return array<string, mixed>
     */
    public function compared(MaterialProduct $p, string $locale, array $completed): array
    {
        $out = $this->product($p, $locale);
        $out['supplier']['completed_orders'] = $completed[$p->actor_id] ?? 0;

        return $out;
    }

    /** @return array<string, mixed> */
    public function order(MaterialOrder $o, string $locale, string $viewer): array
    {
        $out = [
            'id' => $o->id, 'number' => $o->number, 'side' => $viewer === $o->supplier_actor_id ? 'supplier' : 'customer', 'status' => $o->status,
            'product' => ['id' => $o->product_id, 'name' => $o->product_name], 'supplier_name' => RentalPresenter::providerName($o->supplier_actor_id),
            'unit' => $o->unit, 'quantity' => Quantity::normal((string) $o->quantity), 'delivered_qty' => Quantity::normal((string) $o->delivered_qty),
            'unit_price' => $o->unit_price, 'goods_amount' => $o->goods_amount, 'fulfilment' => $o->fulfilment, 'delivery_fee' => $o->delivery_fee, 'total' => $o->total,
            'site_district' => $this->district($o->site_district, $locale), 'site_area' => $o->site_area, 'needed_by' => $o->needed_by?->toDateString(),
            'note' => $o->note, 'reason' => $o->reason, 'cancelled_by' => $o->cancelled_by,
            'expires_at' => $o->expires_at?->utc()->toIso8601ZuluString(), 'created_at' => $o->created_at->utc()->toIso8601ZuluString(),
            'source' => $o->fromQuote() ? 'quote' : 'product',
        ];
        if ($o->fromQuote()) {
            // Only the two parties ever get an order; the site access note is theirs (the supplier's quote was accepted).
            $rfq = MaterialRfq::query()->find($o->rfq_id);
            $v = MaterialQuoteVersion::query()->find($o->quote_version_id);
            $out['rfq'] = ['id' => $rfq->id, 'number' => $rfq->number, 'site_access' => $rfq->site_access];
            $out['quote'] = ['version' => $v->version, 'items_total' => $v->items_total, 'loading_fee' => $v->loading_fee, 'discount' => $v->discount,
                'tax' => $v->tax, 'tax_note' => $v->tax_note, 'delivery_fee' => $v->delivery_fee, 'total' => $v->total, 'notes' => $v->notes];
        }
        if ($o->relationLoaded('lines') && $o->fromQuote()) {
            $out['lines'] = $o->lines->map(fn (MaterialOrderLine $l) => ['id' => $l->id, 'line_no' => $l->line_no, 'description' => $l->description,
                'offered_spec' => $l->offered_spec, 'alternative' => $l->alternative, 'unit' => $l->unit, 'quantity' => Quantity::normal((string) $l->quantity),
                'delivered_qty' => Quantity::normal((string) $l->delivered_qty), 'unit_price' => $l->unit_price, 'line_total' => $l->line_total])->values()->all();
        }
        if ($o->relationLoaded('deliveries')) {
            $out['deliveries'] = $o->deliveries->sortBy('created_at')->map(fn (MaterialDelivery $d) => ['id' => $d->id, 'line_id' => $d->order_line_id, 'quantity' => Quantity::normal((string) $d->quantity),
                'vehicle' => $d->vehicle, 'note' => $d->note, 'at' => $d->created_at->utc()->toIso8601ZuluString(),
                'customer_ack_at' => $d->customer_ack_at?->utc()->toIso8601ZuluString()])->values()->all();
            $out['issues'] = $o->issues->sortBy('created_at')->map(fn (MaterialIssue $i) => $this->issue($i))->values()->all();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function issue(MaterialIssue $i): array
    {
        return ['id' => $i->id, 'line_id' => $i->order_line_id, 'kind' => $i->kind, 'quantity' => $i->quantity === null ? null : Quantity::normal((string) $i->quantity),
            'description' => $i->description, 'wants' => $i->wants, 'status' => $i->status, 'supplier_note' => $i->supplier_note];
    }

    /** @return array<string, mixed> */
    public function move(MaterialStockMove $m): array
    {
        return ['change' => Quantity::normal((string) $m->change), 'balance' => Quantity::normal((string) $m->balance), 'reason' => $m->reason,
            'order_id' => $m->order_id, 'note' => $m->note, 'at' => $m->created_at->utc()->toIso8601ZuluString()];
    }

    /** @return array<string, mixed> */
    public function message(MaterialMessage $m, string $viewer): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $viewer, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => $m->read_at !== null];
    }
}
