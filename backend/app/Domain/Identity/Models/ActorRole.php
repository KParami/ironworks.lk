<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\Role;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property Role $role */
class ActorRole extends Model
{
    use HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING_VERIFICATION = 'pending_verification';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DEACTIVATED = 'deactivated';

    protected $fillable = ['actor_id', 'role', 'status', 'activated_at'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'activated_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }
}
