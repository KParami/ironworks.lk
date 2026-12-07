<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A direct order for one product (FR-MAT-06/07). */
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

    /** @return HasMany<MaterialIssue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(MaterialIssue::class, 'order_id');
    }
}
