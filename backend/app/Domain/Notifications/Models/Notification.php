<?php

namespace App\Domain\Notifications\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $actor_id
 * @property string $kind
 * @property array<string, mixed> $data
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
class Notification extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'notifications';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected $casts = ['data' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'data' => $this->data, 'read' => $this->read_at !== null,
            'created_at' => $this->created_at->utc()->toIso8601ZuluString()];
    }
}
