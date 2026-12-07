<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Check / maintenance history of a unit (FR-REN-03/08). */
class RentalUnitLog extends Model
{
    use HasUuids;

    protected $table = 'rental_unit_logs';

    protected $guarded = ['*'];

    protected $casts = [];

    public const UPDATED_AT = null;
}
