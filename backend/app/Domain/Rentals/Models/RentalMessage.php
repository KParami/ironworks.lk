<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Private message between the two sides of a booking. */
class RentalMessage extends Model
{
    use HasUuids;

    protected $table = 'rental_messages';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];

    public const UPDATED_AT = null;
}
