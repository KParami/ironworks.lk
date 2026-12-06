<?php

namespace App\Domain\Support\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A support ticket (FR-COM-08, BOP-03). open = waiting for staff · pending_user = waiting for the person ·
 * resolved (person may reply within the reopen window) · closed.
 *
 * @property string $id
 * @property string $reference
 * @property string $user_id
 * @property string $mode
 * @property string $type
 * @property string $priority
 * @property string $status
 * @property string $subject
 * @property string|null $related_reference
 * @property string|null $assigned_staff_id
 * @property bool $escalated
 * @property Carbon $first_response_due_at
 * @property Carbon $resolution_due_at
 * @property Carbon|null $first_response_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $closed_at
 * @property int $reopen_count
 * @property int|null $csat_score
 * @property string|null $csat_comment
 * @property Carbon $last_activity_at
 * @property Carbon $created_at
 */
class SupportTicket extends Model
{
    use HasUuids;

    public const TYPES = ['account', 'verification', 'payments', 'marketplace', 'technical_problem', 'complaint', 'suggestion', 'other'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const OPEN = ['open', 'pending_user'];

    protected $fillable = ['user_id', 'mode', 'type', 'subject', 'related_reference'];

    protected $attributes = ['status' => 'open', 'priority' => 'normal', 'escalated' => false, 'reopen_count' => 0];

    protected function casts(): array
    {
        return [
            'escalated' => 'boolean', 'escalated_at' => 'datetime', 'first_response_due_at' => 'datetime', 'resolution_due_at' => 'datetime',
            'first_response_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'last_activity_at' => 'datetime',
            'csat_score' => 'integer', 'reopen_count' => 'integer',
        ];
    }

    /** @param Builder<SupportTicket> $q */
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

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id')->orderBy('created_at')->orderBy('id');
    }

    public function firstResponseLate(): bool
    {
        return $this->first_response_at === null ? $this->first_response_due_at->isPast() : $this->first_response_at->gt($this->first_response_due_at);
    }

    public function resolutionLate(): bool
    {
        return $this->resolved_at === null ? $this->resolution_due_at->isPast() : $this->resolved_at->gt($this->resolution_due_at);
    }

    /** @return array<string, mixed> What the person sees. Never internal notes, staff names or SLA internals. */
    public function toApi(bool $withMessages = false): array
    {
        $out = [
            'id' => $this->id,
            'reference' => $this->reference,
            'type' => $this->type,
            'status' => $this->status,
            'subject' => $this->subject,
            'related_reference' => $this->related_reference,
            'created_at' => $this->created_at->utc()->toIso8601ZuluString(),
            'last_activity_at' => $this->last_activity_at->utc()->toIso8601ZuluString(),
            'resolved_at' => $this->resolved_at?->utc()->toIso8601ZuluString(),
            'can_reply' => $this->status !== 'closed',
            'can_rate' => in_array($this->status, ['resolved', 'closed'], true) && $this->csat_score === null,
            'rating' => $this->csat_score,
        ];
        if ($withMessages) {
            $out['messages'] = $this->messages->where('internal', false)->map(fn (SupportMessage $m) => [
                'id' => $m->id,
                'from' => $m->author_type, // user | staff | system — staff are shown as "Support team"
                'body' => $m->body,
                'created_at' => $m->created_at->utc()->toIso8601ZuluString(),
                'attachments' => $m->author_type === 'user'
                    ? $m->attachments->map(fn (SupportAttachment $a) => ['file_id' => $a->file_id])->values()->all() : [],
            ])->values()->all();
        }

        return $out;
    }
}
