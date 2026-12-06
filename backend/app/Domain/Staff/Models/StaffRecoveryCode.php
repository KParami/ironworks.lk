<?php

namespace App\Domain\Staff\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One-time MFA recovery code, stored only as a keyed hash. @property string|null $used_at */
class StaffRecoveryCode extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['staff_user_id', 'code_hash'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }
}
