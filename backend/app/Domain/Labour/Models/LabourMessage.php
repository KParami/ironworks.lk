<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Private message between the customer and one offering provider. */
class LabourMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'labour_messages';

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime'];
}
