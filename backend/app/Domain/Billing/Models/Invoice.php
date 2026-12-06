<?php

namespace App\Domain\Billing\Models;

use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A platform invoice (BOP-08). Money and number never change after issue (DB trigger); corrections use a credit note.
 * Separate from quotations or invoices that providers issue to their own customers.
 *
 * @property string $id
 * @property string $number
 * @property string $actor_id
 * @property string $purpose
 * @property string $status
 * @property string $subtotal
 * @property string $discount_total
 * @property string $tax_total
 * @property string $total
 * @property string $paid_total
 * @property array<string, mixed> $bill_to
 * @property array<string, mixed> $seller
 * @property string|null $notes
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property Carbon|null $paid_at
 * @property Carbon|null $cancelled_at
 */
class Invoice extends Model
{
    use HasUuids;

    public const PURPOSES = ['subscription', 'advertising', 'promotion', 'other'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'paid_total' => 'decimal:2',
            'bill_to' => 'array', 'seller' => 'array', 'issued_on' => 'date', 'due_on' => 'date', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('created_at');
    }

    public function creditNote(): HasOne
    {
        return $this->hasOne(CreditNote::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'issued' && $this->due_on->lt(now('Asia/Colombo')->startOfDay());
    }

    /** @return array<string, mixed> */
    public function toApi(bool $full = false): array
    {
        $out = [
            'id' => $this->id,
            'number' => $this->number,
            'purpose' => $this->purpose,
            'status' => $this->status,
            'overdue' => $this->isOverdue(),
            'currency' => 'LKR',
            'total' => $this->total,
            'paid_total' => $this->paid_total,
            'issued_on' => $this->issued_on->toDateString(),
            'due_on' => $this->due_on->toDateString(),
        ];
        if ($full) {
            $out += [
                'subtotal' => $this->subtotal,
                'discount_total' => $this->discount_total,
                'tax_total' => $this->tax_total,
                'bill_to' => $this->bill_to,
                'seller' => $this->seller,
                'notes' => $this->notes,
                'lines' => $this->lines->map(fn (InvoiceLine $l) => [
                    'description' => $l->description, 'quantity' => $l->quantity, 'unit_price' => $l->unit_price,
                    'discount' => $l->discount, 'tax_rate' => $l->tax_rate, 'tax_amount' => $l->tax_amount, 'line_total' => $l->line_total,
                ])->values()->all(),
                'payments' => $this->payments->map(fn (Payment $p) => $p->toApi())->values()->all(),
                'credit_note' => $this->creditNote ? ['number' => $this->creditNote->number, 'amount' => $this->creditNote->amount, 'reason' => $this->creditNote->reason] : null,
            ];
        }

        return $out;
    }
}
