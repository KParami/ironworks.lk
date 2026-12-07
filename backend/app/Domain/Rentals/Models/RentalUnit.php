<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One physical unit. The serial number is private to the provider (FR-REN-03). */
class RentalUnit extends Model
{
    use HasUuids;

    protected $table = 'rental_units';

    protected $guarded = ['*'];

    protected $casts = [];

    /** @return BelongsTo<RentalItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(RentalItem::class, 'item_id');
    }

    /** @return HasMany<RentalBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(RentalBlock::class, 'unit_id');
    }
}
