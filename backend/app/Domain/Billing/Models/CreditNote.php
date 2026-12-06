<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $number
 * @property string $invoice_id
 * @property string $amount
 * @property string $reason
 */
class CreditNote extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
