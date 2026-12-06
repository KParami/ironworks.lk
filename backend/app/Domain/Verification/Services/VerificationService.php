<?php

namespace App\Domain\Verification\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Support\FilePurpose;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Verification\Models\VerificationCase;
use App\Domain\Verification\Models\VerificationDocument;
use App\Support\Api\DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Verification of public-facing roles (FR-ID-05/06, TRUST5-01/04).
 * Applicant side: open a case for a role, attach private documents (uploaded via /files), submit.
 * Staff side (verification.review): take → ask for more / approve with a scope / reject; suspend later.
 * Documents are seen only by the staff member holding the case while it is under review, and every view is audited.
 */
class VerificationService
{
    public const MAX_DOCUMENTS = 10;

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly ConfigService $config,
    ) {}

    // ---------------------------------------------------------------- applicant

    public function open(User $user, Actor $actor, string $roleCode): VerificationCase
    {
        $this->access->authorize($user, $actor, OrgAbility::EditProfile);
        $role = Role::tryFrom($roleCode);
        if ($role === null || ! $role->requiresVerification()) {
            throw new DomainException('verification.role_not_verifiable', 422);
        }
        $actorRole = ActorRole::query()->where('actor_id', $actor->id)->where('role', $role->value)->first();
        if ($actorRole === null || $actorRole->status === ActorRole::STATUS_DEACTIVATED) {
            throw new DomainException('verification.role_not_active', 409);
        }
        if ($actorRole->status === ActorRole::STATUS_SUSPENDED) {
            throw new DomainException('role.suspended', 409);
        }
        $existing = $this->openCase($actor->id, $role->value);
        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($user, $actor, $role) {
                $case = VerificationCase::query()->create(['actor_id' => $actor->id, 'role' => $role->value, 'created_by_user_id' => $user->id]);
                $this->audit->record('verification.opened', $user, $case, ['role' => $role->value]);

                return $case->load('documents'); // keeps wasRecentlyCreated (201 vs 200)
            });
        } catch (UniqueConstraintViolationException) {
            return $this->openCase($actor->id, $role->value) ?? throw new DomainException('verification.not_editable', 409);
        }
    }

    /** @return Collection<int, VerificationCase> */
    public function list(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::EditProfile, mutating: false);

        return VerificationCase::query()->with('documents')->where('actor_id', $actor->id)->latest()->limit(50)->get();
    }

    public function find(User $user, Actor $actor, string $caseId): VerificationCase
    {
        $this->access->authorize($user, $actor, OrgAbility::EditProfile, mutating: false);

        // Another profile's case looks exactly like a missing one.
        return VerificationCase::query()->with('documents')->where('actor_id', $actor->id)->find($caseId)
            ?? throw new DomainException('not_found', 404);
    }

    public function addDocument(User $user, Actor $actor, string $caseId, string $fileId, string $kind): VerificationCase
    {
        if (! in_array($kind, VerificationDocument::KINDS, true)) {
            throw new DomainException('verification.invalid_kind', 422);
        }

        return DB::transaction(function () use ($user, $actor, $caseId, $fileId, $kind) {
            $case = $this->editable($user, $actor, $caseId);
            $file = StoredFile::query()->where('id', $fileId)->where('owner_actor_id', $actor->id)->first();
            if ($file === null) {
                throw new DomainException('not_found', 404); // never reveal other profiles' files
            }
            if ($file->purpose !== FilePurpose::VerificationDocument || ! in_array($file->state, [StoredFile::QUARANTINED, StoredFile::CLEAN], true)) {
                throw new DomainException('verification.file_not_usable', 422);
            }
            if (VerificationDocument::query()->where('file_id', $file->id)->exists()) {
                throw new DomainException('verification.file_already_used', 409);
            }
            if ($case->documents()->count() >= self::MAX_DOCUMENTS) {
                throw new DomainException('verification.too_many_documents', 422);
            }
            $case->documents()->create(['file_id' => $file->id, 'kind' => $kind]);
            $this->audit->record('verification.document_added', $user, $case, ['kind' => $kind]);

            return $case->fresh('documents');
        });
    }

    public function removeDocument(User $user, Actor $actor, string $caseId, string $documentId): VerificationCase
    {
        return DB::transaction(function () use ($user, $actor, $caseId, $documentId) {
            $case = $this->editable($user, $actor, $caseId);
            $doc = $case->documents()->find($documentId) ?? throw new DomainException('not_found', 404);
            $doc->delete();
            $this->audit->record('verification.document_removed', $user, $case, ['kind' => $doc->kind]);

            return $case->fresh('documents');
        });
    }

    public function submit(User $user, Actor $actor, string $caseId, ?string $note): VerificationCase
    {
        return DB::transaction(function () use ($user, $actor, $caseId, $note) {
            $case = $this->editable($user, $actor, $caseId);
            if ($case->documents()->count() === 0) {
                throw new DomainException('verification.documents_required', 422);
            }
            $case->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'applicant_note' => $note === null ? $case->applicant_note : (trim($note) ?: null)])->save();
            $this->audit->record('verification.submitted', $user, $case, ['role' => $case->role, 'documents' => $case->documents()->count()]);

            return $case->fresh('documents');
        });
    }

    // ---------------------------------------------------------------- staff

    public function take(StaffUser $staff, string $caseId): VerificationCase
    {
        return DB::transaction(function () use ($staff, $caseId) {
            $case = $this->lock($caseId);
            if ($case->status !== 'submitted') {
                throw new DomainException('verification.not_waiting', 409);
            }
            $case->forceFill(['status' => 'under_review', 'assigned_staff_id' => $staff->id])->save();
            $this->audit->record('verification.taken', $staff, $case, ['role' => $case->role]);

            return $case;
        });
    }

    public function requestMoreInfo(StaffUser $staff, string $caseId, string $message): VerificationCase
    {
        return DB::transaction(function () use ($staff, $caseId, $message) {
            $case = $this->reviewing($staff, $caseId);
            $case->forceFill(['status' => 'more_info', 'message_to_applicant' => trim($message)])->save();
            $this->audit->record('verification.more_info', $staff, $case, ['role' => $case->role]);

            return $case;
        });
    }

    /** @param list<string> $scope */
    public function approve(StaffUser $staff, string $caseId, array $scope, ?string $message, ?string $staffNote): VerificationCase
    {
        $scope = array_values(array_unique($scope));
        if ($scope === [] || array_diff($scope, VerificationCase::SCOPES) !== []) {
            throw new DomainException('verification.invalid_scope', 422);
        }
        $months = (int) $this->config->effectiveValues()['verification.valid_months'];

        return DB::transaction(function () use ($staff, $caseId, $scope, $message, $staffNote, $months) {
            $case = $this->reviewing($staff, $caseId);
            $unscanned = $case->documents()->whereHas('file', fn ($q) => $q->where('state', '!=', StoredFile::CLEAN))->exists();
            if ($unscanned) {
                throw new DomainException('verification.documents_not_clean', 409);
            }
            $case->forceFill([
                'status' => 'approved', 'scope' => $scope, 'decided_at' => now(), 'decided_by_staff_id' => $staff->id,
                'expires_at' => now()->addMonths($months), 'message_to_applicant' => $message === null ? null : (trim($message) ?: null),
                'staff_note' => $staffNote === null ? null : (trim($staffNote) ?: null),
            ])->save();
            ActorRole::query()->where('actor_id', $case->actor_id)->where('role', $case->role)
                ->whereIn('status', [ActorRole::STATUS_PENDING_VERIFICATION, ActorRole::STATUS_ACTIVE])
                ->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => DB::raw('COALESCE(activated_at, now())'), 'updated_at' => now()]);
            $this->audit->record('verification.approved', $staff, $case, ['role' => $case->role, 'scope' => $scope, 'valid_months' => $months]);

            return $case;
        });
    }

    public function reject(StaffUser $staff, string $caseId, string $message, ?string $staffNote): VerificationCase
    {
        return DB::transaction(function () use ($staff, $caseId, $message, $staffNote) {
            $case = $this->reviewing($staff, $caseId);
            $case->forceFill([
                'status' => 'rejected', 'decided_at' => now(), 'decided_by_staff_id' => $staff->id,
                'message_to_applicant' => trim($message), 'staff_note' => $staffNote === null ? null : (trim($staffNote) ?: null),
            ])->save();
            $this->audit->record('verification.rejected', $staff, $case, ['role' => $case->role]);

            return $case;
        });
    }

    /** Withdraw an approval (fraud, expired licence, complaint): the role stops working until a new approval. */
    public function suspend(StaffUser $staff, string $caseId, string $reason): VerificationCase
    {
        return DB::transaction(function () use ($staff, $caseId, $reason) {
            $case = $this->lock($caseId);
            if ($case->status !== 'approved') {
                throw new DomainException('verification.not_approved', 409);
            }
            $case->forceFill(['status' => 'suspended', 'staff_note' => trim($reason)])->save();
            ActorRole::query()->where('actor_id', $case->actor_id)->where('role', $case->role)
                ->update(['status' => ActorRole::STATUS_SUSPENDED, 'updated_at' => now()]);
            $this->audit->record('verification.suspended', $staff, $case, ['role' => $case->role]);

            return $case;
        });
    }

    /** Case-bound document viewer (TRUST5-04): only the reviewer holding the case, only while under review. */
    public function documentForReviewer(StaffUser $staff, string $caseId, string $documentId): StoredFile
    {
        $case = VerificationCase::query()->find($caseId) ?? throw new DomainException('not_found', 404);
        if ($case->status !== 'under_review' || $case->assigned_staff_id !== $staff->id) {
            throw new DomainException('verification.not_your_case', 403);
        }
        $doc = $case->documents()->with('file')->find($documentId) ?? throw new DomainException('not_found', 404);
        $file = $doc->file;
        if ($file === null || $file->state !== StoredFile::CLEAN || $file->storage_key === null) {
            throw new DomainException('file.not_ready', 409);
        }
        $this->audit->record('verification.document_viewed', $staff, $case, ['document_id' => $doc->id, 'kind' => $doc->kind]);

        return $file;
    }

    /** Approvals past their date go back to "pending verification" (FR-ID-05 re-verify). Run daily. */
    public function expireApprovals(): int
    {
        $count = 0;
        VerificationCase::query()->where('status', 'approved')->where('expires_at', '<', now())->get()
            ->each(function (VerificationCase $case) use (&$count) {
                DB::transaction(function () use ($case) {
                    $newer = VerificationCase::query()->where('actor_id', $case->actor_id)->where('role', $case->role)
                        ->where('status', 'approved')->where('expires_at', '>=', now())->exists();
                    $case->forceFill(['status' => 'suspended', 'staff_note' => 'expired'])->save();
                    if (! $newer) {
                        ActorRole::query()->where('actor_id', $case->actor_id)->where('role', $case->role)->where('status', ActorRole::STATUS_ACTIVE)
                            ->update(['status' => ActorRole::STATUS_PENDING_VERIFICATION, 'updated_at' => now()]);
                    }
                    $this->audit->record('verification.expired', null, $case, ['role' => $case->role]);
                });
                $count++;
            });

        return $count;
    }

    /**
     * What may be shown about a role: checked scope and date only (TRUST5-01/03), never documents.
     *
     * @return array{scope: list<string>, checked_at: string}|null
     */
    public static function publicScope(string $actorId, string $role): ?array
    {
        $case = VerificationCase::query()->where('actor_id', $actorId)->where('role', $role)->where('status', 'approved')
            ->where('expires_at', '>', now())->latest('decided_at')->first();

        return $case === null ? null : ['scope' => $case->scope ?? [], 'checked_at' => $case->decided_at->utc()->toIso8601ZuluString()];
    }

    private function openCase(string $actorId, string $role): ?VerificationCase
    {
        return VerificationCase::query()->with('documents')->where('actor_id', $actorId)->where('role', $role)->whereIn('status', VerificationCase::OPEN)->first();
    }

    private function editable(User $user, Actor $actor, string $caseId): VerificationCase
    {
        $this->access->authorize($user, $actor, OrgAbility::EditProfile);
        $case = VerificationCase::query()->where('actor_id', $actor->id)->lockForUpdate()->find($caseId) ?? throw new DomainException('not_found', 404);
        if (! in_array($case->status, VerificationCase::EDITABLE, true)) {
            throw new DomainException('verification.not_editable', 409);
        }

        return $case;
    }

    private function lock(string $caseId): VerificationCase
    {
        return VerificationCase::query()->lockForUpdate()->find($caseId) ?? throw new DomainException('not_found', 404);
    }

    private function reviewing(StaffUser $staff, string $caseId): VerificationCase
    {
        $case = $this->lock($caseId);
        if ($case->status !== 'under_review') {
            throw new DomainException('verification.not_under_review', 409);
        }
        if ($case->assigned_staff_id !== $staff->id) {
            throw new DomainException('verification.not_your_case', 403);
        }

        return $case;
    }
}
