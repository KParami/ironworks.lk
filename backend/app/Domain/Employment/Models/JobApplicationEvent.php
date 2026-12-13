<?php

namespace App\Domain\Employment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobApplicationEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'job_application_events';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];
}
