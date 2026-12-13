<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A lease record created when a seeker accepts an exact offer version (WH-06). Not a substitute for legal formalities. */
class PropertyLease extends Model
{
    use HasUuids;

    /** Statuses that hold the premises for the dates (database EXCLUDE uses the same list). */
    public const HOLDING = ['accepted', 'confirmed', 'active', 'disputed'];

    protected $table = 'property_leases';

    protected $guarded = ['*'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'acknowledged_at' => 'datetime', 'confirmed_at' => 'datetime'];

    /** @return BelongsTo<PropertyLeaseOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(PropertyLeaseOffer::class, 'offer_id');
    }

    /** @return BelongsTo<PropertyListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(PropertyListing::class, 'listing_id');
    }

    /** @return HasMany<PropertyLeaseEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PropertyLeaseEvent::class, 'lease_id')->orderBy('created_at');
    }
}
