<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One quoted item of an order made from an accepted quote (IW-101). Prices are copied from the accepted version. */
class MaterialOrderLine extends Model
{
    use HasUuids;

    protected $table = 'material_order_lines';

    protected $guarded = ['*'];

    protected $casts = ['alternative' => 'boolean', 'line_no' => 'integer'];
}
