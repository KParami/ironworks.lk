<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Handover or return evidence (FR-REN-06/07). */
class RentalRecord extends Model
{
    use HasUuids;

    protected $table = 'rental_records';

    protected $guarded = ['*'];

    protected $casts = ['unit_codes' => 'array', 'customer_ack_at' => 'datetime'];
}
