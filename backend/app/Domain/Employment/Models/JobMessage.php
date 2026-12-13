<?php

namespace App\Domain\Employment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'job_messages';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];
}
