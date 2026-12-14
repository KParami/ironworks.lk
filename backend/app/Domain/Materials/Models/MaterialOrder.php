<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A direct order for one product (FR-MAT-06/07), or the order made from an accepted quote with one line per item (IW-101). */
class MaterialOrder extends Model
{
    use HasUuids;

    protected $table = 'material_orders';

    protected $guarded = ['*'];

    protected $casts = ['needed_by' => 'date', 'stock_held' => 'boolean', 'expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'dispatched_at' => 'datetime', 'received_at' => 'datetime', 'completed_at' => 'datetime'];

    /** @return BelongsTo<MaterialProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(MaterialProduct::class);
    }

    /** @return HasMany<MaterialDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(MaterialDelivery::class, 'order_id');
    }

    /** @return HasMany<MaterialOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(MaterialOrderLine::class, 'order_id')->orderBy('line_no');
    }

    public function fromQuote(): bool
    {
        return $this->quote_version_id !== null;
    }

    /** @return HasMany<MaterialIssue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(MaterialIssue::class, 'order_id');
    }
}
