<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Enums\Role;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "Who is acting": a person or a business (INT-01, ER-01). Every marketplace record is owned
 * by an actor, and every API mutation names the active actor (X-Actor-Id).
 *
 * @property OwnerType $owner_type
 */
class Actor extends Model
{
    use HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['owner_type', 'user_id', 'organization_id', 'status', 'suspended_at'];

    protected function casts(): array
    {
        return ['owner_type' => OwnerType::class, 'suspended_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(ActorRole::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function hasActiveRole(Role $role): bool
    {
        return $this->roles()->where('role', $role->value)->where('status', ActorRole::STATUS_ACTIVE)->exists();
    }
}
