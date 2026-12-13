<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A seeker's inquiry about one listing (WH-05). */
class PropertyInquiry extends Model
{
    use HasUuids;

    public const OPEN = ['open', 'answered', 'details_requested'];

    protected $table = 'property_inquiries';

    protected $guarded = ['*'];

    protected $casts = ['move_in' => 'date', 'address_shared_at' => 'datetime'];

    /** @return BelongsTo<PropertyListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(PropertyListing::class, 'listing_id');
    }

    /** @return HasMany<PropertyViewing, $this> */
    public function viewings(): HasMany
    {
        return $this->hasMany(PropertyViewing::class, 'inquiry_id');
    }
}
