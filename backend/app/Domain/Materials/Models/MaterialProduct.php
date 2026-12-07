<?php

namespace App\Domain\Materials\Models;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A building material a supplier sells (FR-MAT-02/03). */
class MaterialProduct extends Model
{
    use HasUuids;

    protected $table = 'material_products';

    protected $guarded = ['*'];

    protected $casts = ['attributes' => 'array', 'collect' => 'boolean', 'published' => 'boolean', 'hidden_at' => 'datetime'];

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
}
