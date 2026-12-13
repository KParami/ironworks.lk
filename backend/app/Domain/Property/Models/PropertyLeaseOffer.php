<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One immutable version of a lease offer (WH-06). Only `status` may change; a new version replaces a sent one. */
class PropertyLeaseOffer extends Model
{
    use HasUuids;

    protected $table = 'property_lease_offers';

    protected $guarded = ['*'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'valid_until' => 'date', 'version' => 'integer'];
}
