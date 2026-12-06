<?php

namespace App\Domain\Verification\Models;

use App\Domain\Identity\Models\Actor;
use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A verification case for one role of one profile (FR-ID-05):
 * draft → submitted → under_review → (more_info → submitted …) → approved | rejected; approved → suspended.
 *
 * @property string $id
 * @property string $actor_id
 * @property string $role
 * @property string $status
 * @property string|null $applicant_note
 * @property string|null $message_to_applicant
 * @property string|null $staff_note
 * @property list<string>|null $scope
 * @property string|null $assigned_staff_id
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 */
class VerificationCase extends Model
{
    use HasUuids;

    public const OPEN = ['draft', 'submitted', 'under_review', 'more_info'];

    /** Statuses in which the applicant may change documents and notes. */
    public const EDITABLE = ['draft', 'more_info'];

    /** What a reviewer may confirm. Shown publicly as "what was checked", never the documents. */
    public const SCOPES = ['identity', 'business_registration', 'authorization', 'qualification'];

    protected $fillable = ['actor_id', 'role', 'created_by_user_id'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['scope' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class, 'case_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_staff_id');
    }

    /** @return array<string, mixed> What the applicant sees. Never internal staff notes. */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'role' => $this->role,
            'status' => $this->status,
            'applicant_note' => $this->applicant_note,
            'message' => $this->message_to_applicant,
            'scope' => $this->status === 'approved' ? ($this->scope ?? []) : [],
            'submitted_at' => $this->submitted_at?->utc()->toIso8601ZuluString(),
            'decided_at' => $this->decided_at?->utc()->toIso8601ZuluString(),
            'expires_at' => $this->expires_at?->utc()->toIso8601ZuluString(),
            'documents' => $this->documents->map(fn (VerificationDocument $d) => [
                'id' => $d->id, 'kind' => $d->kind, 'file_id' => $d->file_id,
            ])->values()->all(),
        ];
    }
}
