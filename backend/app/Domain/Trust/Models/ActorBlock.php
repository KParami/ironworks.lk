<?php

namespace App\Domain\Trust\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $blocker_actor_id
 * @property string $blocked_actor_id
 */
class ActorBlock extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'actor_blocks';

    protected $guarded = ['*'];
}
