<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $description
 * @property int $quantity
 * @property string $unit_price
 * @property string $discount
 * @property string $tax_rate
 * @property string $tax_amount
 * @property string $line_total
 */
class InvoiceLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'tax_rate' => 'decimal:2', 'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2', 'quantity' => 'integer'];
    }
}
