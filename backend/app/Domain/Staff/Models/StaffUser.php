<?php

namespace App\Domain\Staff\Models;

use App\Domain\Staff\Support\StaffPermission;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * An admin-console staff member (SUR-03). Password + TOTP; no "remember me".
 *
 * @property string $id
 * @property string $email
 * @property string $name
 * @property string $password
 * @property string|null $mfa_secret
 * @property Carbon|null $mfa_confirmed_at
 * @property Carbon|null $mfa_enrol_by
 * @property int|null $mfa_last_step
 * @property string $status
 * @property bool $is_break_glass
 * @property int $failed_logins
 * @property Carbon|null $locked_until
 * @property Carbon|null $last_login_at
 */
class StaffUser extends Authenticatable
{
    use HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DISABLED = 'disabled';

    protected $table = 'staff_users';

    // Security fields (status, MFA, lock, break-glass) are changed only by StaffAccountService / MfaService.
    protected $fillable = ['email', 'name', 'password'];

    protected $hidden = ['password', 'mfa_secret', 'mfa_last_step'];

    protected $rememberTokenName = ''; // staff sessions are never "remembered"

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_confirmed_at' => 'datetime',
            'mfa_enrol_by' => 'datetime',
            'mfa_last_step' => 'integer',
            'is_break_glass' => 'boolean',
            'failed_logins' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(StaffRoleAssignment::class);
    }

    /** @return list<string> */
    public function roles(): array
    {
        return $this->roleAssignments()->orderBy('role')->pluck('role')->all();
    }

    private ?array $permissionCache = null;

    /** Deny by default: true only when one of the staff member's roles grants it (StaffPermission). */
    public function hasPermission(StaffPermission $permission): bool
    {
        $this->permissionCache ??= array_map(fn ($p) => $p->value, StaffPermission::forRoles($this->roles()));

        return $this->isActive() && in_array($permission->value, $this->permissionCache, true);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function hasMfa(): bool
    {
        return $this->mfa_confirmed_at !== null && $this->mfa_secret !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
