<?php

namespace App\Domain\Audit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One audit record. Read-only after insert: the model refuses saves of existing rows and
 * deletes, and the database trigger refuses UPDATE/DELETE/TRUNCATE as a second wall.
 *
 * @property string $id
 * @property CarbonImmutable $occurred_at
 * @property int $seq
 * @property string $actor_type
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $metadata
 * @property string $prev_hash
 * @property string $hash
 */
class AuditEvent extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['seq'];

    protected $dateFormat = 'Y-m-d H:i:s.uP'; // keep microseconds: they are part of the hash

    protected function casts(): array
    {
        return ['metadata' => 'array', 'seq' => 'integer', 'occurred_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit events are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit events are append-only.'));
    }
}
