<?php

namespace App\Domain\Providers\Models;

use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $actor_id
 * @property string $public_name
 * @property string|null $bio
 * @property string $bio_locale
 * @property int|null $years_experience
 * @property int|null $team_size
 * @property string|null $base_district
 * @property bool $published
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 */
class ProviderProfile extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $casts = ['published' => 'boolean', 'hidden_at' => 'datetime', 'years_experience' => 'integer', 'team_size' => 'integer'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(ProviderService::class, 'profile_id')->orderBy('sort_order');
    }

    public function areas(): HasMany
    {
        return $this->hasMany(ProviderArea::class, 'profile_id')->orderBy('district');
    }
}
