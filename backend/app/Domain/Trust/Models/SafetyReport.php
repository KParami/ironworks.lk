<?php

namespace App\Domain\Trust\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $number
 * @property string $reporter_actor_id
 * @property string $target_type
 * @property string $target_id
 * @property ?string $target_actor_id
 * @property string $reason
 * @property string $status
 */
class SafetyReport extends Model
{
    use HasUuids;

    public const OPEN = ['open', 'reviewing'];

    protected $table = 'safety_reports';

    protected $guarded = ['*'];

    protected $casts = ['urgent' => 'boolean', 'resolved_at' => 'datetime', 'evidence' => 'array'];
}
