<?php

namespace App\Domain\Providers\Models;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $profile_id
 * @property string $category_id
 * @property string $price_basis
 * @property string|null $price_amount
 * @property string|null $unit
 * @property string|null $note
 */
class ProviderService extends Model
{
    use HasUuids;

    public const BASES = ['fixed', 'starting', 'hourly', 'daily', 'per_unit', 'quote_only'];

    protected $guarded = ['*'];

    protected $casts = ['price_amount' => 'decimal:2'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return array<string, mixed> */
    public function toApi(string $locale): array
    {
        return ['category' => $this->category->code, 'title' => $this->category->label($locale), 'price_basis' => $this->price_basis,
            'price_amount' => $this->price_amount, 'unit' => $this->unit, 'note' => $this->note];
    }
}
