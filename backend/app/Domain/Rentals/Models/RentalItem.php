<?php

namespace App\Domain\Rentals\Models;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a rental provider offers (FR-REN-01/02). Public fields only through RentalPresenter. */
class RentalItem extends Model
{
    use HasUuids;

    protected $table = 'rental_items';

    protected $guarded = ['*'];

    protected $casts = ['delivery' => 'boolean', 'published' => 'boolean', 'hidden_at' => 'datetime', 'min_days' => 'integer'];

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Actor, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    /** @return HasMany<RentalUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(RentalUnit::class, 'item_id');
    }
}
