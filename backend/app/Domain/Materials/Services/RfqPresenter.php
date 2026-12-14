<?php

namespace App\Domain\Materials\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialQuoteLine;
use App\Domain\Materials\Models\MaterialQuoteMessage;
use App\Domain\Materials\Models\MaterialQuoteVersion;
use App\Domain\Materials\Models\MaterialRfq;
use App\Domain\Materials\Models\MaterialRfqItem;
use App\Domain\Rentals\Services\RentalPresenter;

/** Shapes for requests for quotation and supplier quotes (IW-098). No phone, NIC or exact site is ever included. */
class RfqPresenter
{
    /** @return array{code: ?string, title: string} */
    private function category(string $id): array
    {
        static $cache = [];
        $l = app()->getLocale();

        return $cache[$id.$l] ??= (function () use ($id, $l) {
            $c = Category::query()->find($id);

            return ['code' => $c?->code, 'title' => (string) $c?->label($l)];
        })();
    }

    /**
     * @param  string  $side  owner | supplier
     * @return array<string, mixed>
     */
    public function rfq(MaterialRfq $r, string $side, bool $showSite = false): array
    {
        $l = app()->getLocale();

        return [
            'id' => $r->id, 'number' => $r->number, 'title' => $r->title, 'notes' => $r->notes, 'source_locale' => $r->source_locale,
            'district' => ['code' => $r->district, 'name' => SriLankaGeo::DISTRICTS[$r->district][$l] ?? $r->district], 'town' => $r->town,
            'required_by' => $r->required_by->toDateString(), 'fulfilment' => $r->fulfilment, 'alternatives_allowed' => $r->alternatives_allowed,
            'status' => $r->status, 'closes_at' => $r->closes_at->utc()->toIso8601ZuluString(),
            'customer' => RentalPresenter::providerName($r->customer_actor_id),
            // The site access note is private to the customer and the supplier whose quote was accepted.
            'site_access' => ($side === 'owner' || $showSite) ? $r->site_access : null,
            'items' => $r->items->map(fn (MaterialRfqItem $i) => ['id' => $i->id, 'line_no' => $i->line_no, 'category' => $this->category($i->category_id),
                'description' => $i->description, 'quantity' => $i->quantity, 'unit' => $i->unit])->values()->all(),
            'quotes_count' => $side === 'owner' ? ($r->quotes_count ?? ($r->relationLoaded('quotes') ? $r->quotes->count() : null)) : null,
            'accepted_version_id' => $side === 'owner' ? $r->accepted_version_id : null,
            // The order made from the accepted quote (IW-101), for the customer only.
            'order_id' => $side === 'owner' && $r->accepted_version_id !== null
                ? MaterialOrder::query()->where('quote_version_id', $r->accepted_version_id)->value('id') : null,
            'created_at' => $r->created_at->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function version(MaterialQuoteVersion $v): array
    {
        return [
            'id' => $v->id, 'version' => $v->version, 'valid_until' => $v->valid_until->toDateString(), 'items_total' => $v->items_total,
            'delivery_fee' => $v->delivery_fee, 'loading_fee' => $v->loading_fee, 'discount' => $v->discount, 'tax' => $v->tax, 'tax_note' => $v->tax_note,
            'total' => $v->total, 'fulfilment' => $v->fulfilment, 'available_from' => $v->available_from->toDateString(), 'notes' => $v->notes,
            'created_at' => $v->created_at->utc()->toIso8601ZuluString(),
            'lines' => $v->lines->map(fn (MaterialQuoteLine $l) => ['item_id' => $l->rfq_item_id, 'available' => $l->available, 'quantity' => $l->quantity,
                'unit_price' => $l->unit_price, 'line_total' => $l->line_total, 'offered_spec' => $l->offered_spec, 'alternative' => $l->alternative])->values()->all(),
        ];
    }

    /**
     * @param  string  $side  customer | supplier
     * @return array<string, mixed>
     */
    public function quote(MaterialQuote $q, string $side, bool $withRfq = true): array
    {
        $accepted = $q->status === 'accepted';
        $out = [
            'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'side' => $side, 'current_version' => $q->current_version,
            'supplier' => ['name' => RentalPresenter::providerName($q->supplier_actor_id)],
            'versions' => $q->versions->map(fn (MaterialQuoteVersion $v) => $this->version($v))->values()->all(),
            'updated_at' => $q->updated_at->utc()->toIso8601ZuluString(),
        ];
        if ($withRfq) {
            $out['rfq'] = $this->rfq($q->rfq, $side === 'customer' ? 'owner' : 'supplier', $accepted);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function message(MaterialQuoteMessage $m, string $actorId): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $actorId, 'body' => $m->body, 'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => $m->read_at !== null];
    }
}
