<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Immutable version of a supplier quote (database trigger refuses updates and deletes).
 *
 * @property string $id
 * @property string $quote_id
 * @property int $version
 */
class MaterialQuoteVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'material_quote_versions';

    protected $guarded = ['*'];

    protected $casts = ['valid_until' => 'date', 'available_from' => 'date'];

    /** @return HasMany<MaterialQuoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(MaterialQuoteLine::class, 'version_id');
    }
}
