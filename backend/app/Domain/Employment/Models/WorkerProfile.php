<?php

namespace App\Domain\Employment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WorkerProfile extends Model
{
    use HasUuids;

    protected $table = 'worker_profiles';

    protected $guarded = ['*'];

    protected $casts = ['skills' => 'array', 'languages' => 'array', 'districts' => 'array', 'job_types' => 'array', 'available_from' => 'date', 'alerts' => 'boolean'];
}
