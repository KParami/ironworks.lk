<?php

namespace App\Domain\Staff\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Staff\Models\StaffInvite;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * One-time set-up links for staff added in the admin console (IW-138). A link is made by someone allowed to
 * propose staff changes, only for an account that has never signed in, is shown once, works once and expires in
 * 48 hours. Only its SHA-256 is stored. Using it sets the password; MFA enrolment follows at first sign-in.
 */
class StaffInviteService
{
    public const HOURS = 48;

    public function __construct(private readonly AuditLog $audit) {}

    public function issue(StaffUser $maker, StaffUser $target): string
    {
        if ($maker->id === $target->id) {
            throw new DomainException('staff_change.self', 403);
        }
        if ($target->last_login_at !== null || $target->status !== StaffUser::STATUS_ACTIVE) {
            throw new DomainException('staff_invite.not_allowed', 409); // existing accounts use the server command instead
        }
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($maker, $target, $token) {
            StaffInvite::query()->where('staff_user_id', $target->id)->whereNull('used_at')->update(['used_at' => now()]); // older links stop working
            StaffInvite::query()->create(['staff_user_id' => $target->id, 'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(self::HOURS), 'created_by_staff_id' => $maker->id]);
            $this->audit->record('staff.invite_issued', $maker, $target);
        });

        return $token;
    }

    public function find(string $token): ?StaffInvite
    {
        if (! preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $invite = StaffInvite::query()->where('token_hash', hash('sha256', $token))->first();

        return $invite !== null && $invite->used_at === null && $invite->expires_at->isFuture() ? $invite : null;
    }

    public function redeem(string $token, string $password): StaffUser
    {
        Validator::make(['password' => $password], ['password' => ['required', 'string', 'max:200',
            Password::min((int) config('ironworks.staff.min_password_length'))->letters()->mixedCase()->numbers()]])->validate();

        return DB::transaction(function () use ($token, $password) {
            $invite = StaffInvite::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if ($invite === null || $invite->used_at !== null || ! $invite->expires_at->isFuture()) {
                throw new DomainException('staff_invite.invalid', 410);
            }
            $staff = StaffUser::query()->lockForUpdate()->findOrFail($invite->staff_user_id);
            if ($staff->last_login_at !== null) {
                throw new DomainException('staff_invite.invalid', 410);
            }
            $staff->forceFill(['password' => $password])->save();
            $invite->forceFill(['used_at' => now()])->save();
            $this->audit->record('staff.invite_used', $staff, $staff);

            return $staff;
        });
    }
}
