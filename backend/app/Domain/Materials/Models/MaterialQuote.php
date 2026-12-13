<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier's quote on a request; the terms live in immutable versions.
 *
 * @property string $id
 * @property string $rfq_id
 * @property string $supplier_actor_id
 * @property string $status
 * @property int $current_version
 */
class MaterialQuote extends Model
{
    use HasUuids;

    protected $table = 'material_quotes';

    protected $guarded = ['*'];

    /** @return BelongsTo<MaterialRfq, $this> */
    public function rfq(): BelongsTo
    {
        return $this->belongsTo(MaterialRfq::class, 'rfq_id');
    }

    /** @return HasMany<MaterialQuoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MaterialQuoteVersion::class, 'quote_id')->orderBy('version');
    }
}
