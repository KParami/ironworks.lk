<?php

namespace App\Domain\Staff\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $staff_user_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property string|null $created_by_staff_id
 */
class StaffInvite extends Model
{
    use HasUuids;

    protected $fillable = ['staff_user_id', 'token_hash', 'expires_at', 'created_by_staff_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
