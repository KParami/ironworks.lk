<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A worker a labour provider can send. No NIC or phone here (FR-LAB-01). */
class LabourWorker extends Model
{
    use HasUuids;

    protected $table = 'labour_workers';

    protected $guarded = ['*'];

    protected $casts = ['skills' => 'array', 'active' => 'boolean', 'experience_years' => 'integer', 'certificates' => 'array', 'work_radius_km' => 'integer', 'available_from' => 'date'];
}
