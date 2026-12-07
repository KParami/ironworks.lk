<?php

namespace App\Domain\Rentals\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A unit is busy on these days (booking, maintenance or manual). The database refuses overlaps. */
class RentalBlock extends Model
{
    use HasUuids;

    protected $table = 'rental_blocks';

    protected $guarded = ['*'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'released_at' => 'datetime'];

    /** @return BelongsTo<RentalUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'unit_id');
    }
}
