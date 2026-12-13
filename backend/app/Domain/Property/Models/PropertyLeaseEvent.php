<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only lease record entry: handover, notice, payment declaration, return… */
class PropertyLeaseEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'property_lease_events';

    protected $guarded = ['*'];

    protected $casts = ['event_date' => 'date'];
}
