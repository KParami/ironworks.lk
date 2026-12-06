<?php

namespace App\Domain\Privacy\Models;

use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A legal/dispute hold: while active, retention jobs and account deletion skip the subject (PRIV-04).
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $reason
 * @property Carbon $review_by
 * @property Carbon|null $released_at
 */
class LegalHold extends Model
{
    use HasUuids;

    protected $fillable = ['subject_type', 'subject_id', 'reason', 'review_by', 'created_by_staff_id'];

    protected function casts(): array
    {
        return ['review_by' => 'date', 'released_at' => 'datetime'];
    }

    /** @param Builder<LegalHold> $q */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('released_at');
    }

    public static function isHeld(string $type, string $id): bool
    {
        return self::query()->active()->where('subject_type', $type)->where('subject_id', $id)->exists();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'created_by_staff_id');
    }
}
