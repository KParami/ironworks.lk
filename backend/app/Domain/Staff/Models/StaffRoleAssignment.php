<?php

namespace App\Domain\Staff\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property string $staff_user_id @property string $role @property string|null $granted_by_staff_id */
class StaffRoleAssignment extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['staff_user_id', 'role', 'granted_by_staff_id'];
}
