<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Private message between customer and supplier of an order. */
class MaterialMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'material_messages';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];
}
