<?php

namespace App\Domain\Staff\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $kind
 * @property array<string, mixed> $payload
 * @property string $reason
 * @property string $maker_staff_id
 * @property string|null $checker_staff_id
 * @property string|null $target_staff_id
 * @property string $state
 * @property string|null $decision_note
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
class StaffChangeRequest extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['kind', 'payload', 'reason', 'maker_staff_id', 'target_staff_id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'datetime'];
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'maker_staff_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'checker_staff_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'target_staff_id');
    }
}
