<?php

namespace App\Domain\Billing\Models;

use App\Domain\Files\Models\StoredFile;
use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment against an invoice (FR-PAY-06). Bank transfer / deposit: the payer submits the reference and slip;
 * finance staff check it against the bank statement; at or above the approval amount a second person approves.
 *
 * @property string $id
 * @property string $invoice_id
 * @property string $method
 * @property string $amount
 * @property Carbon $paid_on
 * @property string $reference
 * @property string|null $slip_file_id
 * @property string $status
 * @property string|null $checked_by_staff_id
 * @property string|null $approved_by_staff_id
 * @property string|null $staff_note
 * @property string|null $message_to_payer
 * @property string|null $receipt_number
 * @property Carbon|null $approved_at
 * @property Carbon|null $checked_at
 * @property Carbon $created_at
 */
class Payment extends Model
{
    use HasUuids;

    public const OPEN = ['submitted', 'awaiting_approval'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'checked_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'slip_file_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'checked_by_staff_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'approved_by_staff_id');
    }

    /** @return array<string, mixed> What the payer sees (no staff names or internal notes). */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'method' => $this->method,
            'amount' => $this->amount,
            'paid_on' => $this->paid_on->toDateString(),
            'reference' => $this->reference,
            'status' => $this->status === 'awaiting_approval' ? 'submitted' : $this->status,
            'receipt_number' => $this->receipt_number,
            'message' => $this->message_to_payer,
        ];
    }
}
