<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Privacy\Models\LegalHold;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Api\DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Legal/dispute holds with reason and review date (PRIV-04). Every change is audited. */
class LegalHoldService
{
    private const TABLES = ['user' => 'users', 'organization' => 'organizations', 'file' => 'files'];

    public function __construct(private readonly AuditLog $audit) {}

    public function place(StaffUser $staff, string $type, string $subjectId, string $reason, Carbon $reviewBy): LegalHold
    {
        $table = self::TABLES[$type] ?? throw new DomainException('hold.invalid', 422);
        if (! DB::table($table)->where('id', $subjectId)->exists()) {
            throw new DomainException('hold.subject_not_found', 422);
        }
        if (LegalHold::isHeld($type, $subjectId)) {
            throw new DomainException('hold.already_held', 409);
        }
        if ($reviewBy->isPast() || $reviewBy->gt(now()->addYears(2))) {
            throw new DomainException('hold.review_date', 422);
        }

        return DB::transaction(function () use ($staff, $type, $subjectId, $reason, $reviewBy) {
            $hold = LegalHold::query()->create(['subject_type' => $type, 'subject_id' => $subjectId, 'reason' => trim($reason), 'review_by' => $reviewBy->toDateString(), 'created_by_staff_id' => $staff->id]);
            $this->audit->record('legal_hold.placed', $staff, $hold, ['subject_type' => $type, 'subject_id' => $subjectId, 'review_by' => $reviewBy->toDateString()]);

            return $hold;
        });
    }

    public function release(StaffUser $staff, string $holdId, string $note): LegalHold
    {
        return DB::transaction(function () use ($staff, $holdId, $note) {
            $hold = LegalHold::query()->lockForUpdate()->find($holdId) ?? throw new DomainException('not_found', 404);
            if ($hold->released_at !== null) {
                throw new DomainException('hold.already_released', 409);
            }
            $hold->forceFill(['released_at' => now(), 'released_by_staff_id' => $staff->id, 'release_note' => trim($note)])->save();
            $this->audit->record('legal_hold.released', $staff, $hold, ['subject_type' => $hold->subject_type, 'subject_id' => $hold->subject_id]);

            return $hold;
        });
    }
}
