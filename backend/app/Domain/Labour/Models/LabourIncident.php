<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Labour part 2 (IW-099). */
class LabourIncident extends Model
{
    use HasUuids;

    protected $table = 'labour_incidents';

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $casts = ['occurred_on' => 'date'];
}
