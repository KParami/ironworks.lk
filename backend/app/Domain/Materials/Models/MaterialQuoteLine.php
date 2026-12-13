<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One priced line of a quote version, answering one request line. */
class MaterialQuoteLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'material_quote_lines';

    protected $guarded = ['*'];

    protected $casts = ['available' => 'boolean', 'alternative' => 'boolean'];
}
