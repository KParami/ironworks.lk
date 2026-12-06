<?php

namespace App\Domain\Config\Models;

use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int|null $version
 * @property int $schema_version
 * @property string $state
 * @property array<string, mixed> $values
 * @property int|null $based_on_version
 * @property string|null $note
 * @property string $created_by_staff_id
 * @property string|null $change_request_id
 * @property Carbon|null $effective_at
 * @property Carbon|null $published_at
 */
class ConfigVersion extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const PUBLISHED = 'published';

    public const REJECTED = 'rejected';

    public const DISCARDED = 'discarded';

    protected $fillable = ['schema_version', 'values', 'based_on_version', 'note', 'created_by_staff_id'];

    protected function casts(): array
    {
        return ['values' => 'array', 'effective_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'created_by_staff_id');
    }
}
