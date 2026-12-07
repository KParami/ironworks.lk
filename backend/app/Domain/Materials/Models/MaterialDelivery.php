<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One delivery or collection of part or all of an order (FR-MAT-07/08). */
class MaterialDelivery extends Model
{
    use HasUuids;

    protected $table = 'material_deliveries';

    protected $guarded = ['*'];

    protected $casts = ['customer_ack_at' => 'datetime'];
}
