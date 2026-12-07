<?php

namespace App\Domain\Jobs\Models;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $number
 * @property string $customer_actor_id
 * @property string $category_id
 * @property string $title
 * @property string $description
 * @property string $source_locale
 * @property string $district
 * @property string|null $area
 * @property string $scope
 * @property string|null $budget_min
 * @property string|null $budget_max
 * @property string $timing
 * @property string $status
 * @property Carbon $closes_at
 * @property string|null $awarded_quote_id
 * @property Carbon|null $awarded_at
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 * @property Carbon $created_at
 */
class ServiceRequest extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'open', 'scope' => 'both', 'timing' => 'flexible'];

    protected $casts = ['closes_at' => 'datetime', 'awarded_at' => 'datetime', 'completed_at' => 'datetime', 'hidden_at' => 'datetime', 'budget_min' => 'decimal:2', 'budget_max' => 'decimal:2'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Actor::class, 'customer_actor_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'request_id');
    }

    public function isOpenForQuotes(): bool
    {
        return $this->status === 'open' && $this->hidden_at === null && $this->closes_at->isFuture();
    }
}
