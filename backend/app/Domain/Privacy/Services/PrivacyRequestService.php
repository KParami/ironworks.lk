<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Privacy\Models\PrivacyRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Api\DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Privacy requests (PRIV-03): the person submits after a recent sign-in (identity check), a privacy
 * officer (privacy.manage) takes the request, then completes or rejects it with a note the person sees.
 * Every step is audited; request text is never copied into the audit log.
 */
class PrivacyRequestService
{
    public function __construct(
        private readonly AuditLog $audit,
        private readonly ConfigService $config,
    ) {}

    public function submit(User $user, AuthSession $session, string $type, ?string $details): PrivacyRequest
    {
        if (! in_array($type, PrivacyRequest::TYPES, true)) {
            throw new DomainException('privacy.invalid_type', 422);
        }
        if ($user->status === User::STATUS_DELETED) {
            throw new DomainException('account.deletion_not_allowed', 409);
        }
        if ($session->created_at === null || $session->created_at->lt(now()->subMinutes(AccountDeletionService::REAUTH_MINUTES))) {
            throw new DomainException('auth.reauth_required', 403);
        }
        $details = $details === null ? null : trim($details);
        if ($type === 'correction' && ($details === null || mb_strlen($details) < 10)) {
            throw new DomainException('privacy.details_required', 422);
        }
        $days = (int) $this->config->effectiveValues()['privacy.request_due_days'];

        try {
            return DB::transaction(function () use ($user, $type, $details, $days) {
                $req = PrivacyRequest::query()->create(['user_id' => $user->id, 'type' => $type, 'details' => $details === '' ? null : $details, 'due_at' => now()->addDays($days)]);
                $this->audit->record('privacy_request.submitted', $user, $req, ['type' => $type]);

                return $req->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('privacy.request_open', 409);
        }
    }

    public function take(StaffUser $staff, string $id): PrivacyRequest
    {
        return DB::transaction(function () use ($staff, $id) {
            $req = $this->lock($id);
            if ($req->status !== 'submitted') {
                throw new DomainException('privacy.not_open', 409);
            }
            $req->forceFill(['status' => 'in_progress', 'assigned_staff_id' => $staff->id])->save();
            $this->audit->record('privacy_request.taken', $staff, $req, ['type' => $req->type]);

            return $req;
        });
    }

    public function close(StaffUser $staff, string $id, string $outcome, string $note): PrivacyRequest
    {
        if (! in_array($outcome, ['completed', 'rejected'], true)) {
            throw new DomainException('privacy.invalid_outcome', 422);
        }

        return DB::transaction(function () use ($staff, $id, $outcome, $note) {
            $req = $this->lock($id);
            if ($req->status !== 'in_progress') {
                throw new DomainException('privacy.not_open', 409);
            }
            if ($req->assigned_staff_id !== $staff->id) {
                throw new DomainException('privacy.not_assigned', 403);
            }
            $req->forceFill(['status' => $outcome, 'outcome_note' => trim($note), 'closed_at' => now(), 'closed_by_staff_id' => $staff->id])->save();
            $this->audit->record('privacy_request.'.$outcome, $staff, $req, ['type' => $req->type, 'late' => $req->closed_at->gt($req->due_at)]);

            return $req;
        });
    }

    private function lock(string $id): PrivacyRequest
    {
        return PrivacyRequest::query()->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
    }
}
