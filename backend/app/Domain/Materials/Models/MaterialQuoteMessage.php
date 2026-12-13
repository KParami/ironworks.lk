<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Private message between the customer and one quoting supplier. */
class MaterialQuoteMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'material_quote_messages';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];
}
