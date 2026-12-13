<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Check-in location given with the recorder's consent (IW-100, FR-LAB-05). Rounded to 4 decimals (about 11 m), kept only
 * `labour.location_retention_days`, then deleted; the attendance keeps only `location_recorded`.
 */
class LabourCheckLocation extends Model
{
    use HasUuids;

    protected $table = 'labour_check_locations';

    protected $guarded = ['*'];

    protected $casts = ['captured_at' => 'datetime', 'accuracy_m' => 'integer'];
}
