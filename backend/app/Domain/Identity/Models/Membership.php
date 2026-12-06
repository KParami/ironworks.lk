<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\OrgRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property OrgRole $org_role
 * @property string $status
 */
class Membership extends Model
{
    use HasUuids;

    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = ['user_id', 'organization_id', 'org_role', 'status', 'invited_by_user_id', 'accepted_at', 'revoked_at'];

    protected function casts(): array
    {
        return [
            'org_role' => OrgRole::class,
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
