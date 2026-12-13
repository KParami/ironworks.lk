<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer's request for workers: skills × quantity for dates (FR-LAB-03). */
class LabourRequest extends Model
{
    use HasUuids;

    protected $table = 'labour_requests';

    protected $guarded = ['*'];

    protected $casts = ['positions' => 'array', 'start_date' => 'date', 'end_date' => 'date', 'expires_at' => 'datetime', 'hidden_at' => 'datetime',
        'urgent' => 'boolean', 'long_term' => 'boolean', 'provides' => 'array'];

    /** @return HasMany<LabourOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(LabourOffer::class, 'request_id');
    }
}
