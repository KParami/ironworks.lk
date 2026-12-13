<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PropertyMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'property_messages';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];
}
