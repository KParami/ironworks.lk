<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A proposed or confirmed visit (WH-05). Not a tenancy commitment. */
class PropertyViewing extends Model
{
    use HasUuids;

    protected $table = 'property_viewings';

    protected $guarded = ['*'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'alt_starts_at' => 'datetime', 'exclusive' => 'boolean'];
}
