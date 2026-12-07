<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer's rental booking (FR-REN-04…08). */
class RentalBooking extends Model
{
    use HasUuids;

    protected $table = 'rental_bookings';

    protected $guarded = ['*'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'proposed_start' => 'date', 'proposed_end' => 'date', 'extension_end' => 'date', 'delivery' => 'boolean', 'with_operator' => 'boolean', 'quantity' => 'integer', 'expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'handed_over_at' => 'datetime', 'acknowledged_at' => 'datetime', 'returned_at' => 'datetime', 'completed_at' => 'datetime'];

    /** @return BelongsTo<RentalItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(RentalItem::class, 'item_id');
    }

    /** @return HasMany<RentalBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(RentalBlock::class, 'booking_id');
    }

    /** @return HasMany<RentalRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(RentalRecord::class, 'booking_id');
    }

    /** @return HasMany<RentalCharge, $this> */
    public function charges(): HasMany
    {
        return $this->hasMany(RentalCharge::class, 'booking_id');
    }
}
