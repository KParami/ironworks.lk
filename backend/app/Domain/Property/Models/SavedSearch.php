<?php

namespace App\Domain\Property\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $actor_id
 * @property string $module
 * @property string $name
 * @property array<string, mixed> $filters
 * @property bool $alerts
 */
class SavedSearch extends Model
{
    use HasUuids;

    protected $table = 'saved_searches';

    protected $guarded = ['*'];

    protected $casts = ['filters' => 'array', 'alerts' => 'boolean', 'checked_at' => 'datetime', 'last_notified_at' => 'datetime'];
}
