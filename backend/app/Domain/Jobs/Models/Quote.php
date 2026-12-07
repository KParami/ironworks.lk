<?php

namespace App\Domain\Jobs\Models;

use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $request_id
 * @property string $provider_actor_id
 * @property int $version
 * @property string $amount
 * @property string $price_basis
 * @property string|null $unit
 * @property string $includes
 * @property string $message
 * @property int|null $start_in_days
 * @property int|null $duration_days
 * @property Carbon $valid_until
 * @property string $status
 */
class Quote extends Model
{
    use HasUuids;

    public const BASES = ['fixed', 'hourly', 'daily', 'per_unit', 'estimate'];

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'active', 'version' => 1, 'includes' => 'both'];

    protected $casts = ['valid_until' => 'date', 'amount' => 'decimal:2', 'version' => 'integer'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Actor::class, 'provider_actor_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(QuoteMessage::class)->orderBy('created_at');
    }
}
