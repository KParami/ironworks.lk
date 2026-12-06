<?php

namespace App\Domain\Privacy\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's privacy request (PRIV-03): access, export, correction, objection or other.
 * Deletion has its own flow (POST /me/deletion); marketing withdrawal is the consent switch.
 *
 * @property string $id
 * @property string $user_id
 * @property string $type
 * @property string $status
 * @property string|null $details
 * @property Carbon $due_at
 * @property string|null $assigned_staff_id
 * @property string|null $outcome_note
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 */
class PrivacyRequest extends Model
{
    use HasUuids;

    public const TYPES = ['access', 'export', 'correction', 'objection', 'other'];

    public const OPEN = ['submitted', 'in_progress'];

    protected $fillable = ['user_id', 'type', 'details', 'due_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @param Builder<PrivacyRequest> $q */
    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('status', self::OPEN);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_staff_id');
    }

    /** @return array<string, mixed> What the person sees about their own request. */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'details' => $this->details,
            'due_at' => $this->due_at->utc()->toIso8601ZuluString(),
            'created_at' => $this->created_at->utc()->toIso8601ZuluString(),
            'closed_at' => $this->closed_at?->utc()->toIso8601ZuluString(),
            'outcome_note' => $this->outcome_note,
        ];
    }
}
