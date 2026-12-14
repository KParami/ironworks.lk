<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\IndividualProfile;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Privacy\Models\LegalHold;
use App\Domain\Privacy\Models\PrivacyRequest;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Account deletion with a recovery window (FR-ID-07, PRIV-03/04, MOB-C04 store rule, OD-17 direction).
 * request → deletion_pending (signed out everywhere, may sign in again to cancel) → after the window
 * the account is anonymised: phone, email, name and files removed; IDs kept only so marketplace
 * history and audit records stay consistent. An active legal hold postpones the final step.
 */
class AccountDeletionService
{
    /** Sign-in must be this recent to request deletion (re-authentication). */
    public const REAUTH_MINUTES = 30;

    public function __construct(
        private readonly AuditLog $audit,
        private readonly ConfigService $config,
        private readonly TokenService $tokens,
    ) {}

    public function request(User $user, AuthSession $session): User
    {
        if ($user->status !== User::STATUS_ACTIVE && $user->status !== User::STATUS_SUSPENDED) {
            throw new DomainException('account.deletion_not_allowed', 409);
        }
        if ($session->created_at === null || $session->created_at->lt(now()->subMinutes(self::REAUTH_MINUTES))) {
            throw new DomainException('auth.reauth_required', 403);
        }
        $this->assertNotLastOwner($user);
        $days = (int) $this->config->effectiveValues()['retention.account_recovery_days'];

        return DB::transaction(function () use ($user, $days) {
            $user->forceFill([
                'status' => User::STATUS_DELETION_PENDING,
                'deletion_requested_at' => now(),
                'deletion_due_at' => now()->addDays($days),
            ])->save();
            AuthSession::query()->where('user_id', $user->id)->whereNull('revoked_at')->get()
                ->each(fn (AuthSession $s) => $this->tokens->revokeSession($s, 'account_deletion'));
            $this->audit->record('account.deletion_requested', $user, $user, ['recovery_days' => $days]);

            return $user;
        });
    }

    public function cancel(User $user): User
    {
        if ($user->status !== User::STATUS_DELETION_PENDING || $user->deletion_due_at?->isPast()) {
            throw new DomainException('account.deletion_not_pending', 409);
        }

        return DB::transaction(function () use ($user) {
            $user->forceFill(['status' => User::STATUS_ACTIVE, 'deletion_requested_at' => null, 'deletion_due_at' => null])->save();
            $this->audit->record('account.deletion_cancelled', $user, $user);

            return $user;
        });
    }

    /** Final step, run by the retention job. Returns false when postponed by a legal hold. */
    public function finalize(User $user): bool
    {
        if (LegalHold::isHeld('user', $user->id)) {
            $this->audit->record('account.deletion_postponed_hold', null, $user);

            return false;
        }

        DB::transaction(function () use ($user) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($user->status !== User::STATUS_DELETION_PENDING) {
                return;
            }
            $actorId = $user->personalActor?->id;

            // Personal files: bytes and rows, unless a file itself is held.
            if ($actorId !== null) {
                $disk = Storage::disk((string) config('ironworks.files.disk'));
                StoredFile::query()->where('owner_actor_id', $actorId)->get()->each(function (StoredFile $f) use ($disk) {
                    if (LegalHold::isHeld('file', $f->id)) {
                        return;
                    }
                    if ($f->storage_key !== null) {
                        $disk->delete($f->storage_key);
                    }
                    $f->delete();
                });
                ActorRole::query()->where('actor_id', $actorId)->update(['status' => ActorRole::STATUS_DEACTIVATED, 'updated_at' => now()]);
            }
            Membership::query()->where('user_id', $user->id)->whereIn('status', [Membership::STATUS_ACTIVE, Membership::STATUS_INVITED])
                ->update(['status' => Membership::STATUS_REVOKED, 'revoked_at' => now(), 'updated_at' => now()]);
            IndividualProfile::query()->where('user_id', $user->id)->delete();
            // Request text may hold personal details; the request rows stay as evidence of what was asked and answered.
            PrivacyRequest::query()->where('user_id', $user->id)->update(['details' => null, 'updated_at' => now()]);
            AuthSession::query()->where('user_id', $user->id)->delete(); // tokens cascade
            DB::table('devices')->where('user_id', $user->id)->update(['push_token' => null, 'push_token_hash' => null, 'updated_at' => now()]);
            DB::table('idempotency_keys')->where('user_id', $user->id)->delete();

            // Anonymise the account row: the number is freed for a new account, nothing identifies the person.
            $user->forceFill([
                'phone_e164' => '',
                'phone_hash' => hash('sha256', 'deleted:'.$user->id.':'.bin2hex(random_bytes(16))),
                'email' => null, 'email_verified_at' => null, 'pending_email' => null, 'email_token_hash' => null, 'email_token_expires_at' => null,
                'status' => User::STATUS_DELETED,
                'deleted_at' => now(),
            ])->save();
            $this->audit->record('account.deleted', null, $user);
        });

        return true;
    }

    private function assertNotLastOwner(User $user): void
    {
        $owned = Membership::query()->where('user_id', $user->id)->where('status', Membership::STATUS_ACTIVE)
            ->where('org_role', OrgRole::Owner->value)->pluck('organization_id');
        foreach ($owned as $orgId) {
            $others = Membership::query()->where('organization_id', $orgId)->where('status', Membership::STATUS_ACTIVE)
                ->where('org_role', OrgRole::Owner->value)->where('user_id', '!=', $user->id)->exists();
            if (! $others) {
                throw new DomainException('account.last_owner', 409); // transfer or close the business first
            }
        }
    }
}
