<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** An itemised extra charge the customer accepts or disputes (FR-REN-07). */
class RentalCharge extends Model
{
    use HasUuids;

    protected $table = 'rental_charges';

    protected $guarded = ['*'];

    protected $casts = [];
}
