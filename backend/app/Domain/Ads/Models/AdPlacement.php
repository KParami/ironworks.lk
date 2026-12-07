<?php

namespace App\Domain\Ads\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Where adverts can appear (FR-ADS-01). Price per day is set by staff (OD-16); empty = not for sale yet.
 *
 * @property string $id
 * @property string $code
 * @property array<string, string> $name
 * @property string $surface
 * @property int $slots
 * @property string|null $price_per_day
 * @property int $image_width
 * @property int $image_height
 * @property bool $active
 */
class AdPlacement extends Model
{
    use HasUuids;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['name' => 'array', 'price_per_day' => 'decimal:2', 'active' => 'boolean', 'slots' => 'integer'];
    }

    public function label(?string $loc = null): string
    {
        $loc ??= app()->getLocale();

        return $this->name[$loc] ?? $this->name['en'] ?? $this->code;
    }

    public function forSale(): bool
    {
        return $this->active && $this->price_per_day !== null;
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return ['code' => $this->code, 'name' => $this->name, 'surface' => $this->surface, 'slots' => $this->slots,
            'price_per_day' => $this->price_per_day, 'image_width' => $this->image_width, 'image_height' => $this->image_height, 'for_sale' => $this->forSale()];
    }
}
