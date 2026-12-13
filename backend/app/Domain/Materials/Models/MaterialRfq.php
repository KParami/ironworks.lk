<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Request for quotation with several lines (IW-098).
 *
 * @property string $id
 * @property string $number
 * @property string $customer_actor_id
 * @property string $status
 * @property string $district
 * @property ?string $accepted_version_id
 */
class MaterialRfq extends Model
{
    use HasUuids;

    protected $table = 'material_rfqs';

    protected $guarded = ['*'];

    protected $casts = ['required_by' => 'date', 'closes_at' => 'datetime', 'awarded_at' => 'datetime', 'alternatives_allowed' => 'boolean'];

    /** @return HasMany<MaterialRfqItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MaterialRfqItem::class, 'rfq_id')->orderBy('line_no');
    }

    /** @return HasMany<MaterialQuote, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(MaterialQuote::class, 'rfq_id');
    }
}
