<?php

namespace App\Domain\Finance\Models;

use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One ledger entry (ADR-019). Amount is a decimal string ("1500.00"); reversals are negative.
 *
 * @property string $id
 * @property string $entry_no
 * @property string $kind
 * @property string $category_id
 * @property string $amount
 * @property Carbon $occurred_on
 * @property string $description
 * @property string|null $counterparty
 * @property string|null $reference
 * @property string $source_type
 * @property string|null $reversal_of
 * @property string $status
 * @property string $created_by_staff_id
 * @property string|null $decided_by_staff_id
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 */
class LedgerEntry extends Model
{
    use HasUuids;

    protected $fillable = [];

    protected function casts(): array
    {
        // 'decimal:2' keeps the value a string; never cast money to float.
        return ['amount' => 'decimal:2', 'occurred_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LedgerCategory::class, 'category_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'created_by_staff_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'decided_by_staff_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }
}
