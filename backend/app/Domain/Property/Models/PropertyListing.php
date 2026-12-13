<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An industrial property offered for rent and/or lease (WH-02/03). `exact_address` and `exact_point` are encrypted and
 * never part of a public response; `public_lat/lng` are coarsened when saved.
 */
class PropertyListing extends Model
{
    use HasUuids;

    protected $table = 'property_listings';

    protected $guarded = ['*'];

    protected $hidden = ['exact_address', 'exact_point'];

    protected $casts = [
        'for_rent' => 'boolean', 'for_lease' => 'boolean', 'truck_access' => 'boolean', 'three_phase' => 'boolean', 'water' => 'boolean',
        'security' => 'boolean', 'office' => 'boolean', 'exclusive_viewings' => 'boolean', 'attributes' => 'array', 'available_from' => 'date',
        'exact_address' => 'encrypted', 'exact_point' => 'encrypted', 'submitted_at' => 'datetime', 'published_at' => 'datetime',
        'confirmed_at' => 'datetime', 'expires_at' => 'datetime', 'reminded_at' => 'datetime',
    ];

    /** @return HasMany<PropertyInquiry, $this> */
    public function inquiries(): HasMany
    {
        return $this->hasMany(PropertyInquiry::class, 'listing_id');
    }
}
