<?php

namespace App\Domain\Identity\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person who signs in with a mobile number (FR-ID-01).
 * The plain number is encrypted; it is never serialized (PRIV-02).
 *
 * @property string $id
 * @property string $phone_e164
 * @property string $phone_hash
 * @property string|null $email
 * @property string $preferred_locale
 * @property string $status
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DELETION_PENDING = 'deletion_pending';

    public const STATUS_DELETED = 'deleted';

    protected $fillable = ['phone_e164', 'phone_hash', 'email', 'preferred_locale', 'status'];

    protected $hidden = ['phone_e164', 'phone_hash', 'remember_token', 'email_token_hash'];

    protected function casts(): array
    {
        return [
            'phone_e164' => 'encrypted',
            'suspended_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'deletion_due_at' => 'datetime',
            'deleted_at' => 'datetime',
            'notify_sms' => 'boolean',
            'notify_email' => 'boolean',
            'email_verified_at' => 'datetime',
            'email_token_expires_at' => 'datetime',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function profile(): HasOne
    {
        return $this->hasOne(IndividualProfile::class, 'user_id');
    }

    public function personalActor(): HasOne
    {
        return $this->hasOne(Actor::class, 'user_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Error code when a non-active account tries a new action (the wording differs for a pending deletion). */
    public function inactiveErrorCode(): string
    {
        return $this->status === self::STATUS_DELETION_PENDING ? 'account.deletion_pending' : 'account.suspended';
    }

    /** Masked for display, e.g. +9477*****67 — never the full number in UI or logs. */
    public function maskedPhone(): string
    {
        $p = $this->phone_e164;

        return substr($p, 0, 5).str_repeat('*', max(0, strlen($p) - 7)).substr($p, -2);
    }

    // OTP users have no password; these keep Laravel's guard contract satisfied.
    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
