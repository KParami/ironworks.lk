<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Stock ledger row; never changed or deleted (FR-MAT-03). */
class MaterialStockMove extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'material_stock_moves';

    protected $guarded = ['*'];

    protected $casts = ['created_at' => 'datetime'];
}
