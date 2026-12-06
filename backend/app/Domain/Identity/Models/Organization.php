<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A business (FR-ID-02). BR number is private and encrypted (FR-ID-06, PRIV-02). */
class Organization extends Model
{
    use HasUuids;

    protected $fillable = ['legal_name', 'trading_name', 'business_type', 'br_number', 'website', 'status'];

    protected $hidden = ['br_number'];

    protected function casts(): array
    {
        return ['br_number' => 'encrypted'];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function actor(): HasOne
    {
        return $this->hasOne(Actor::class, 'organization_id');
    }

    public function displayName(): string
    {
        return $this->trading_name ?: $this->legal_name;
    }
}
